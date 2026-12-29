<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\Opd;
use App\Models\PackageItem;
use App\Models\RequestLink;
use App\Models\Result;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\RequestExport;
use App\Support\RequestLinks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Pengajuan tanpa akun lewat surat resmi, Tim Verifikasi mewakili OPD, dan tautan status/hasil (docs/20). */
class LetterRequestTest extends WorkflowTestCase
{
    private Opd $opd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->opd = Opd::whereNotIn('id', User::whereNotNull('opd_id')->pluck('opd_id'))->firstOrFail(); // OPD tanpa akun
    }

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function payload(array $letter = []): array
    {
        $item = PackageItem::where('name', 'Subdomain baru')->firstOrFail();

        return [
            'title' => 'Subdomain dari surat',
            'letter' => array_filter($letter + ['number' => '555/12/2026', 'date' => '2026-12-01', 'file' => UploadedFile::fake()->create('surat.pdf', 20),
                'contact_name' => 'Budi Kontak', 'contact_email' => '', 'contact_phone' => '0812000111', 'signatory' => 'Kepala Dinas'], fn ($v) => $v !== null),
            'items' => [['package_item_id' => $item->id, 'stage_key' => 'dns', 'data' => ['subdomain' => 'surat']]],
            'cards' => ['s_surat' => ['ringkasan' => 'RAHASIA-ISIAN']],
            'files' => ['s_surat' => ['surat' => UploadedFile::fake()->create('permohonan.pdf', 5)]],
        ];
    }

    private function enter(string $by = 'verifikasi'): ServiceRequest
    {
        $this->actingAs($this->u($by))->post("/ajukan-surat/SUB/{$this->opd->id}", $this->payload())->assertSessionHasNoErrors()->assertRedirect();

        return ServiceRequest::where('channel', 'letter')->latest('id')->firstOrFail();
    }

    private function token(ServiceRequest $r): string
    {
        return $r->link()->first()->token;
    }

    /** Jalankan permohonan subdomain sampai hasil akhir terkirim. */
    private function finish(ServiceRequest $r, ?string $note = 'Panduan dikirim lewat email.'): Result
    {
        $this->as('verifikasi@spbe.test');
        $this->e->verify($r->stages()->where('type', 'verification')->first());
        $s = $r->stages()->where('type', 'team')->first();
        $this->actingAs($s->team->workers()->first());
        $this->e->accept($s->fresh());
        $this->as('verifikasi@spbe.test');
        foreach (CardInstance::where('service_request_id', $r->id)->where('kind', 'request')->where('status', 'open')->get() as $c) {
            $this->e->respondCard($c, ...$this->answers($c), user: $this->u('verifikasi'));
        }
        $this->actingAs($s->team->workers()->first());
        $this->e->complete($s->fresh(), 'Catatan internal tim');
        $this->as('verifikasi@spbe.test');
        $kons = $r->stages()->where('type', 'consolidation')->first();
        if ($kons->status === 'ready') {
            $this->e->consolidate($kons, 'Berita acara subdomain', UploadedFile::fake()->create('hasil.pdf', 9), null, $note);
        }

        return $r->results()->first();
    }

    public function test_surat_masuk_antrean_verifikasi_dan_terbuka_bagi_admin_opd(): void
    {
        foreach (['verifikasi', 'adminweb'] as $by) {
            $r = $this->enter($by);
            $this->assertNull($r->user_id);
            $this->assertSame('verifikasi', $r->status);
            $this->assertSame($this->u($by)->id, $r->entered_by);
            $this->assertNotNull($r->link);
        }
        $this->actingAs($this->u('verifikasi'))->get("/permohonan/{$r->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('request.user', 'Budi Kontak')->where('request.letter.contact_phone', '0812000111')->where('request.can_cancel', true)->has('request.letter.link'));
        $this->get("/permohonan/{$r->id}/surat")->assertOk();
        $this->get('/permohonan?tab=semua&jalur=letter')->assertInertia(fn ($p) => $p->where('requests.total', 2));

        // Admin OPD yang akunnya dibuat belakangan ikut melihat, tanpa tautan umum dan tanpa nama petugas.
        $admin = User::create(['name' => 'Admin Baru', 'email' => 'baru@spbe.test', 'role' => 'opd', 'opd_id' => $this->opd->id, 'is_opd_admin' => true, 'password' => 'password', 'email_verified_at' => now()])->fresh();
        $page = $this->actingAs($admin)->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];
        $this->assertNull($page['request']['letter']['link']);
        $this->assertStringNotContainsString($this->u('adminweb')->name, json_encode(collect($page)->only(['request', 'activities'])));
        $this->actingAs($this->u('opd.bkd'))->get("/permohonan/{$r->id}")->assertForbidden();
        $this->get("/permohonan/{$r->id}/surat")->assertForbidden();

        // Tim lain melihat nama kontak saja.
        $r->stages()->create(['stage_key' => 'x', 'phase_key' => $r->current_phase, 'type' => 'team', 'name' => 'X', 'status' => 'waiting', 'team_id' => $this->u('pse')->workTeamIds()[0]]);
        $this->actingAs($this->u('pse'))->get("/permohonan/{$r->id}")
            ->assertInertia(fn ($p) => $p->where('request.letter.contact_name', 'Budi Kontak')->where('request.letter.contact_phone', null)->where('request.letter.link', null));
    }

    public function test_penolakan_jalur_surat(): void
    {
        $n = ServiceRequest::count();
        $url = "/ajukan-surat/SUB/{$this->opd->id}";
        foreach (['pse', 'opd.bkd', 'superadmin', 'pimpinan'] as $who) {
            $this->actingAs($this->u($who))->get('/ajukan-surat')->assertForbidden();
            $this->get($url)->assertForbidden();
            $this->post($url, $this->payload())->assertForbidden();
        }
        $this->actingAs($this->u('verifikasi'));
        $this->get("/ajukan-surat/PSE/{$this->opd->id}")->assertNotFound();
        $this->post("/ajukan-surat/PSE/{$this->opd->id}", $this->payload())->assertForbidden();
        $this->post($url, $this->payload(['file' => null]))->assertSessionHasErrors('letter.file');
        $this->post($url, $this->payload(['contact_phone' => null]))->assertSessionHasErrors('letter.contact_email');
        $this->post($url, $this->payload(['date' => now()->addDays(3)->toDateString()]))->assertSessionHasErrors('letter.date');
        $this->assertSame($n, ServiceRequest::count());

        Service::where('code', 'SUB')->update(['allow_letter' => false]);
        $this->get('/ajukan-surat')->assertInertia(fn ($p) => $p->has('services', 0));
        $this->post($url, $this->payload())->assertForbidden();
    }

    public function test_sakelar_jalur_hanya_untuk_pengelola_layanan(): void
    {
        $s = Service::where('code', 'PSE')->firstOrFail();
        $this->actingAs($this->u('verifikasi'))->put("/penyusun/{$s->id}/jalur", ['allow_letter' => true])->assertForbidden();
        $this->actingAs($this->u('adminweb'))->put("/penyusun/{$s->id}/jalur", ['allow_letter' => true])->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->allow_letter);
    }

    public function test_tim_verifikasi_dikabari_dan_mengisi_atas_nama_opd(): void
    {
        $r = $this->enter('adminweb');
        $ver = $this->u('verifikasi2');
        $ver->notifications()->delete();
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($r->stages()->where('type', 'verification')->first(), 'Surat kurang stempel');
        $this->assertTrue($ver->notifications()->get()->contains(fn ($n) => str_contains($n->data['body'], 'Sampaikan ke Budi Kontak') && str_contains($n->data['body'], 'stempel')));

        $card = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->firstOrFail();
        [$v, $f] = $this->answers($card);
        foreach (['adminweb', 'superadmin', 'pse', 'opd.bkd'] as $who) {
            $this->actingAs($this->u($who))->post("/kartu/{$card->id}/respons", ['values' => $v, 'files' => $f])->assertForbidden();
        }
        $this->actingAs($this->u('verifikasi'))->post("/kartu/{$card->id}/respons", ['values' => $v, 'files' => $f])->assertSessionHasNoErrors();
        $this->assertSame('responded', $card->fresh()->status);
        $this->assertStringContainsString($this->u('verifikasi')->name.' atas nama OPD', $r->activities()->where('action', 'card_responded')->first()->description);
    }

    public function test_mengisi_permohonan_berakun_hanya_di_layanan_jalur_surat(): void
    {
        foreach (['SUB' => 302, 'PSE' => 403] as $code => $status) {
            $r = $this->submit($code);
            $card = CardInstance::create(['service_request_id' => $r->id, 'kind' => 'request', 'status' => 'open', 'title' => 'Uji', 'purpose' => 'card', 'components' => []]);
            $this->actingAs($this->u('verifikasi'))->post("/kartu/{$card->id}/respons", ['values' => []])->assertStatus($status);
            // Permohonan berakun tidak pernah punya tautan umum.
            $this->post("/permohonan/{$r->id}/tautan")->assertForbidden();
            $this->assertNull($r->link()->first());
        }
    }

    public function test_tautan_status_tanpa_isian_lalu_hasil_lewat_tombol(): void
    {
        $r = $this->enter();
        $t = $this->token($r);
        $this->assertStringNotContainsString($t, (string) RequestLink::first()->getRawOriginal('token'), 'Token disimpan terenkripsi.');
        auth()->logout();
        $html = $this->get("/status/{$t}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->getContent();
        $this->assertStringContainsString($r->ticket_no, $html);
        foreach (['RAHASIA-ISIAN', 'Budi Kontak', '0812000111', $r->title, $this->u('verifikasi')->name] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }

        $res = $this->finish($r);
        $res->path || $res->update(['path' => UploadedFile::fake()->create('hasil.pdf', 9)->store('x'), 'original_name' => 'hasil.pdf']);
        $res->update(['message' => 'Panduan dikirim lewat email.']);
        auth()->logout();
        $html = $this->get("/status/{$t}")->assertOk()->assertSee('Panduan dikirim lewat email.')->assertSee('Unduh hasil')->getContent();
        $this->assertStringNotContainsString('Catatan internal tim', $html);
        $this->get("/status/{$t}/hasil/{$res->id}")->assertStatus(405);
        $this->post("/status/{$t}/hasil/{$res->id}")->assertOk()->assertDownload('hasil.pdf');

        // Hasil permohonan lain tidak bisa diambil lewat tautan ini.
        $other = Result::where('service_request_id', '!=', $r->id)->whereNotNull('path')->firstOrFail();
        $this->post("/status/{$t}/hasil/{$other->id}")->assertNotFound();
    }

    public function test_tautan_diganti_dan_dicabut(): void
    {
        $r = $this->enter();
        $old = $this->token($r);
        $this->actingAs($this->u('pse'))->post("/permohonan/{$r->id}/tautan")->assertForbidden();
        $this->actingAs($this->u('verifikasi'))->post("/permohonan/{$r->id}/tautan")->assertSessionHasNoErrors();
        $new = $this->token($r);
        $this->get("/status/{$old}")->assertNotFound()->assertSee('Tautan tidak berlaku');
        $this->get("/status/{$new}")->assertOk();
        $this->delete("/permohonan/{$r->id}/tautan")->assertSessionHasNoErrors();
        $this->get("/status/{$new}")->assertNotFound();
        $this->assertNull(RequestLinks::find($new));
    }

    public function test_pesan_hasil_dan_ekspor(): void
    {
        $r = $this->enter();
        $res = $this->finish($r);
        $this->actingAs($this->u('pse'))->put("/hasil/{$res->id}/pesan", ['message' => 'x'])->assertForbidden();
        $this->actingAs($this->u('verifikasi'))->put("/hasil/{$res->id}/pesan", ['message' => 'Pesan baru'])->assertSessionHasNoErrors();
        $this->get('/status/'.$this->token($r))->assertSee('Pesan baru');

        $path = RequestExport::build($r->fresh(), $this->u('verifikasi'));
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertNotFalse($zip->locateName('surat/surat.pdf'));
        $this->assertStringContainsString('555/12/2026', $zip->getFromName('ringkasan.html'));
        $zip->close();
        unlink($path);
        $this->assertSame('selesai', $r->fresh()->status);
        Storage::assertExists($r->letter_path);
    }

    /** Uji 30 Des, G1: formulir pemohon tanpa akun adalah pekerjaan Tim Verifikasi, bukan "Menunggu pihak lain". */
    public function test_formulir_pemohon_tanpa_akun_masuk_antrean_verifikasi(): void
    {
        $r = $this->enter('adminweb');
        $ver = $r->stages()->where('type', 'verification')->first();
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($ver, 'Surat kurang stempel');
        $data = \App\Support\MemberDashboard::for($this->u('verifikasi'));
        $this->assertTrue(collect($data['queue'])->firstWhere('id', $ver->id)['fill']);
        $this->assertNotContains($ver->id, array_column($data['waitingOpd'], 'id'));

        $berakun = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($berakun, 'f1.ver'), 'Surat kurang stempel');
        $data = \App\Support\MemberDashboard::for($this->u('verifikasi'));
        $this->assertContains($this->st($berakun, 'f1.ver')->id, array_column($data['waitingOpd'], 'id'), 'Pemohon berakun mengisi sendiri');
    }
}
