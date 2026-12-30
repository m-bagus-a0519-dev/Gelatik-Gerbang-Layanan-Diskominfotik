<?php

namespace Tests\Feature\Workflow;

use App\Models\Card;
use App\Models\CardInstance;
use App\Models\Package;
use App\Models\Result;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use App\Models\User;
use App\Workflow\DefinitionValidator;
use App\Workflow\WaitReminders;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Tahap B2: keluaran dan masukan paket, lampiran teknis hasil resmi dan penerbitan ulang, salinan paket saat terbit,
 * penutupan oleh tim, waktu menunggu OPD, tahap opsional mengikuti isian, pengingat titik tunggu.
 */
class TahapB2Test extends WorkflowTestCase
{
    /** Pengembangan aplikasi sampai fase 2 diverifikasi; hosting dijawab sesuai $hosting. */
    private function appAtTesting(bool $hosting = true): ServiceRequest
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $u = User::where('opd_id', $r->opd_id)->first();
        $this->actingAs($u);
        foreach (CardInstance::where('service_request_id', $r->id)->where('status', 'open')->orderByRaw("purpose = 'opening'")->get() as $ci) {
            [$vals, $files] = $this->answers($ci);
            if ($ci->service_card_key === 'serah_terima') {
                $vals['hosting'] = $hosting;
            }
            $this->e->respondCard($ci, $vals, $files, $u);
        }
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));

        return $r->fresh();
    }

    private function finishTesting(ServiceRequest $r): void
    {
        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban', 'uji_keamanan' => 'uji.keamanan'] as $key => $user) {
            $this->as("{$user}@spbe.test");
            $this->e->accept($this->st($r, $key));
            $this->e->complete($this->st($r, $key), null, 'berhasil', 'lolos', $this->outputs($key));
        }
    }

    private function page(ServiceRequest $r, string $email): array
    {
        return $this->actingAs(User::where('email', $email)->first())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];
    }

    public function test_keluaran_wajib_dan_lampiran_resmi_ikut_hasil(): void
    {
        $r = $this->appAtTesting();
        $this->as('uji.keamanan@spbe.test');
        $this->e->accept($this->st($r, 'uji_keamanan'));
        try {
            $this->e->complete($this->st($r, 'uji_keamanan'), null);
            $this->fail('Keluaran wajib harus dilampirkan');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('outputs.laporan', $e->errors());
        }
        $this->finishTestingRest($r);
        $this->assertSame(4, StageOutput::where('service_request_id', $r->id)->count());

        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f2.kons'), 'Berita acara hasil uji', UploadedFile::fake()->create('ba.pdf', 5), null, null);
        $result = Result::where('service_request_id', $r->id)->where('phase_key', 'f2')->firstOrFail();
        $this->assertSame(4, StageOutput::where('result_id', $result->id)->count(), 'Laporan keempat sub-tim terlampir otomatis');

        $props = $this->page($r, 'opd.bkd@spbe.test');
        $this->assertCount(4, collect($props['results'])->firstWhere('id', $result->id)['attachments']);
        $out = StageOutput::where('service_request_id', $r->id)->first();
        $this->get("/keluaran/{$out->id}")->assertOk();
    }

    private function finishTestingRest(ServiceRequest $r): void
    {
        $this->e->complete($this->st($r, 'uji_keamanan'), null, 'berhasil', 'lolos', $this->outputs('uji_keamanan'));
        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban'] as $key => $user) {
            $this->as("{$user}@spbe.test");
            $this->e->accept($this->st($r, $key));
            $this->e->complete($this->st($r, $key), null, 'berhasil', 'lolos', $this->outputs($key));
        }
    }

    public function test_opd_tidak_bisa_mengunduh_keluaran_internal_dan_tim_melihat_masukan(): void
    {
        $r = $this->appAtTesting();
        $this->finishTesting($r);
        $out = StageOutput::where('service_request_id', $r->id)->where('output_key', 'laporan')->firstOrFail();
        $this->actingAs(User::where('email', 'opd.bkd@spbe.test')->first())->get("/keluaran/{$out->id}")->assertForbidden();
        $this->actingAs(User::where('email', 'uji.fungsi@spbe.test')->first())->get("/keluaran/{$out->id}")->assertOk();

        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f2.kons'), 'BA', null, 'https://x.go.id/ba', null);
        $needs = collect($this->page($r, 'pse@spbe.test')['stages'])->firstWhere('key', 'registrasi_pse')['needs'];
        $this->assertSame('uji-keamanan:laporan', $needs[0]['ref']);
        $this->assertCount(1, $needs[0]['outputs'], 'Registrasi PSE membaca laporan uji keamanan');
    }

    public function test_layanan_terbit_memakai_salinan_paket_sampai_terbit_ulang(): void
    {
        $pkg = Package::where('code', 'pse-registrasi')->first();
        $admin = User::where('email', 'pse@spbe.test')->first();
        $payload = fn (string $title) => ['name' => $pkg->name, 'is_active' => true, 'items' => [], 'outputs' => $pkg->outputs, 'inputs' => $pkg->inputs,
            'cards' => $pkg->cards->map(fn ($c) => ['id' => $c->id, 'title' => $c->id === $pkg->cards->first()->id ? $title : $c->title, 'description' => $c->description,
                'kind' => $c->kind, 'show_when' => $c->show_when, 'components' => $c->components])->all()];
        $this->actingAs($admin)->put("/paket/{$pkg->id}", $payload('Data PSE versi baru'))->assertSessionHasNoErrors();
        $this->assertSame(2, $pkg->fresh()->version);

        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 'registrasi_pse'));
        $this->assertSame(1, CardInstance::where('service_request_id', $r->id)->where('title', 'Data PSE')->count(), 'Masih memakai salinan saat terbit');

        $svc = Service::where('code', 'PSE')->first();
        $web = User::where('email', 'adminweb@spbe.test')->first();
        $props = $this->actingAs($web)->get("/penyusun/{$svc->id}/versi/{$svc->active_version_id}")->viewData('page')['props'];
        $this->assertSame([['code' => 'pse-registrasi', 'name' => $pkg->name, 'used' => 1, 'current' => 2]], $props['packageChanges']);
        $this->post("/penyusun/{$svc->id}/versi/{$svc->active_version_id}/draf");
        $draft = $svc->versions()->where('status', 'draft')->firstOrFail();
        $this->post("/penyusun/{$svc->id}/versi/{$draft->id}/terbitkan")->assertSessionHasNoErrors();

        $r2 = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r2, 'f1.ver'));
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r2, 'registrasi_pse'));
        $this->assertSame(0, CardInstance::where('service_request_id', $r2->id)->where('title', 'like', 'Data PSE%')->count(), 'Sudah ditanyakan di formulir pengajuan');
        $labels = CardInstance::where('service_request_id', $r2->id)->where('purpose', 'service')->get()->flatMap(fn ($c) => array_column($c->components, 'label'));
        $this->assertContains('Data PSE versi baru', $labels, 'Memakai tugas terkini');

        $this->actingAs($admin)->put("/paket/{$pkg->id}", ['is_active' => false] + $payload('x'))->assertSessionHas('error');
        $this->assertTrue($pkg->fresh()->is_active, 'Paket yang dipakai layanan terbit tidak bisa dinonaktifkan');
    }

    public function test_penutupan_oleh_tim_tanpa_konsolidasi(): void
    {
        $r = $this->submit('RPT');
        $this->assertSame('ready', $this->st($r, 'siapkan')->status, 'Tanpa isian bertanda periksa: diloloskan otomatis');
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'siapkan'));
        $this->e->complete($this->st($r, 'siapkan'), null, 'berhasil', 'Tautan: https://zoom.us/j/123 kode 4455');
        $r->refresh();
        $this->assertSame('selesai', $r->status);
        $this->assertSame('done', $this->st($r, 'f1.kons')->status);
        $this->assertStringContainsString('zoom.us', Result::where('service_request_id', $r->id)->value('note'));
        $ver = User::where('email', 'verifikasi@spbe.test')->first();
        $this->assertFalse($ver->notifications()->where('data', 'like', '%Siap dikonsolidasi%')->where('data', 'like', '%'.$r->ticket_no.'%')->exists());
    }

    public function test_waktu_menunggu_opd_tercatat(): void
    {
        $this->travelTo('2027-01-04 09:00'); // Senin: yang dihitung hanya hari kerja, jadi dua hari berikutnya tidak boleh akhir pekan
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 'registrasi_pse'));
        $this->assertSame('waiting_opd', $this->st($r, 'registrasi_pse')->status);
        $this->travel(2)->days();
        $this->respondAll($r, 'registrasi_pse');
        $s = $this->st($r, 'registrasi_pse');
        $this->assertSame('in_progress', $s->status);
        $this->assertGreaterThanOrEqual(2 * 86400, $s->opd_wait_seconds);
        $this->assertNull($s->waiting_since);
        $dash = $this->actingAs(User::where('email', 'pse@spbe.test')->first())->get('/beranda')->viewData('page')['props'];
        $this->assertNotContains($s->id, collect($dash['waitingOpd'])->pluck('id')->all());
    }

    public function test_tahap_opsional_mengikuti_isian_hosting(): void
    {
        foreach ([true, false] as $hosting) {
            $r = $this->appAtTesting($hosting);
            $this->finishTesting($r);
            $this->as('verifikasi@spbe.test');
            $this->e->consolidate($this->st($r, 'f2.kons'), 'BA', null, 'https://x.go.id/ba', null);
            $verify = collect(collect($this->page($r, 'verifikasi@spbe.test')['stages'])->firstWhere('key', 'f3.ver')['actions'])->firstWhere('type', 'verify');
            $this->assertSame($hosting, collect($verify['optional'])->firstWhere('key', 'deployment')['suggested']);
            $this->assertNull(collect($verify['optional'])->firstWhere('key', 'integrasi')['suggested'], 'Integrasi tidak dikaitkan ke isian');
        }
    }

    public function test_pengingat_titik_tunggu_dan_tutup_tidak_dilanjutkan(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->assertSame('jeda', $r->fresh()->status);
        $this->travel(15)->days();
        $this->assertSame(['reminded' => 2, 'overdue' => 0], WaitReminders::run(), 'Permohonan ini dan contoh jeda Musrenbang');
        $this->assertSame(['reminded' => 0, 'overdue' => 0], WaitReminders::run(), 'Tidak mengingatkan dua kali sehari');
        $this->travel(80)->days();
        $this->assertSame(['reminded' => 0, 'overdue' => 2], WaitReminders::run());

        $this->actingAs(User::where('email', 'ids@spbe.test')->first())->post("/permohonan/{$r->id}/tidak-dilanjutkan", ['reason' => 'x'])->assertForbidden();
        $this->actingAs(User::where('email', 'verifikasi@spbe.test')->first())->post("/permohonan/{$r->id}/tidak-dilanjutkan", ['reason' => 'OPD tidak merespons 3 bulan.'])
            ->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('tidak_dilanjutkan', $r->status);
        $this->assertTrue($r->isClosed());
        $this->assertSame(0, CardInstance::where('service_request_id', $r->id)->where('status', 'open')->count());
        $this->post("/permohonan/{$r->id}/tidak-dilanjutkan", ['reason' => 'lagi'])->assertSessionHasErrors();
    }

    public function test_terbitkan_ulang_hasil_resmi(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $old = Result::where('service_request_id', $r->id)->firstOrFail();
        $this->actingAs(User::where('email', 'ids@spbe.test')->first())
            ->post("/hasil/{$old->id}/terbitkan-ulang", ['title' => 'x', 'link' => 'https://x.go.id', 'reason' => 'salah'])->assertForbidden();
        $this->actingAs(User::where('email', 'verifikasi@spbe.test')->first())
            ->post("/hasil/{$old->id}/terbitkan-ulang", ['title' => 'Surat pertimbangan teknis (perbaikan)', 'link' => 'https://x.go.id/v2', 'reason' => 'Nomor surat salah.'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($old->fresh()->replaced_by);
        $this->assertSame('jeda', $r->fresh()->status, 'Alur tidak mundur');
        $props = $this->page($r, 'opd.bkd@spbe.test');
        $this->assertTrue(collect($props['results'])->firstWhere('id', $old->id)['replaced']);
        $this->post("/hasil/{$old->id}/terbitkan-ulang", ['title' => 'x', 'link' => 'https://x.go.id', 'reason' => 'x'])->assertForbidden();
    }

    public function test_pemeriksaan_aturan_tahap(): void
    {
        $def = Service::where('code', 'APP')->first()->activeVersion->definition;
        $bad = $def;
        $bad['phases'][2]['stages'][1]['optional_field'] = 'serah_terima.tidak_ada';
        $bad['phases'][0]['closing'] = 'entah';
        $msgs = array_column(DefinitionValidator::errors((new DefinitionValidator)->validate($bad)), 'message');
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'isian ya/tidak yang tidak ada')));
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'Cara menutup bagian')));

        $noTest = $def;
        unset($noTest['phases'][1]);
        $noTest['phases'] = array_values($noTest['phases']);
        $issues = (new DefinitionValidator)->validate($noTest);
        $this->assertTrue(collect($issues)->contains(fn ($i) => ($i['level'] ?? '') === 'warning' && str_contains($i['message'], 'uji-keamanan:laporan')));
    }

    public function test_fitur_beku_nonaktif_tidak_berpengaruh(): void
    {
        foreach (['opsional_ikut_isian', 'pengingat_titik_tunggu'] as $k) {
            \App\Models\FeatureSwitch::where('key', $k)->first()->update(['status' => 'inactive']);
        }
        $r = $this->appAtTesting(true);
        $this->finishTesting($r);
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f2.kons'), 'BA', null, 'https://x.go.id/ba', null);
        $verify = collect(collect($this->page($r, 'verifikasi@spbe.test')['stages'])->firstWhere('key', 'f3.ver')['actions'])->firstWhere('type', 'verify');
        $this->assertNull(collect($verify['optional'])->firstWhere('key', 'deployment')['suggested'], 'Tanpa saran otomatis');
        $this->travel(15)->days();
        $this->artisan('portal:pengingat')->expectsOutputToContain('nonaktif')->assertSuccessful();
        $this->assertSame(0, \App\Models\RequestPhase::whereNotNull('reminded_at')->count());
    }

    public function test_pemeriksaan_penyusun_di_server(): void
    {
        $service = Service::where('code', 'APP')->first();
        $version = $service->versions()->where('status', 'published')->first();
        $this->actingAs(User::where('email', 'ids@spbe.test')->first())
            ->postJson("/penyusun/{$service->id}/versi/{$version->id}/periksa", ['definition' => $version->definition])->assertForbidden();
        $admin = User::where('role', 'admin_web')->first();
        $ok = $this->actingAs($admin)->postJson("/penyusun/{$service->id}/versi/{$version->id}/periksa", ['definition' => $version->definition])->assertOk()->json('issues');
        $this->assertSame([], array_values(array_filter($ok, fn ($i) => ($i['level'] ?? 'error') !== 'warning')));
        $bad = $version->definition;
        $bad['phases'][0]['stages'][] = ['key' => 'yatim', 'name' => 'Tahap tanpa tim', 'team' => null, 'after' => []];
        $this->assertNotEmpty($this->actingAs($admin)->postJson("/penyusun/{$service->id}/versi/{$version->id}/periksa", ['definition' => $bad])->json('issues'));
    }
}
