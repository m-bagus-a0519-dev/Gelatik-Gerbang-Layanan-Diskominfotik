<?php

namespace Tests\Feature\Workflow;

use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Result;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Models\StageOutput;
use App\Models\User;
use App\Support\RequestExport;
use App\Workflow\Handover;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Serah terima antartim (docs/28 R4): kirim apa pun bentuknya, terima sepanjang jalur, periksa, kembalikan, kirim pengganti. */
class SerahTerimaTest extends WorkflowTestCase
{
    /** Verifikasi → dns → cek → akhir, dan cabang "samping" yang sejajar dengan dns. Berhenti saat dns dikerjakan. */
    private function mulai(): ServiceRequest
    {
        $svc = Service::where('code', 'SUB')->first();
        $def = $svc->activeVersion->definition;
        Package::where('code', $def['phases'][0]['stages'][0]['package'])->firstOrFail()
            ->update(['outputs' => [['key' => 'subdomain_aktif', 'label' => 'Subdomain aktif', 'required' => false, 'official' => true]]]);
        array_push($def['phases'][0]['stages'],
            ['key' => 'cek', 'team' => 'SANDI', 'package' => 'sandi-tte', 'name' => 'Cek sertifikat', 'after' => ['dns']],
            ['key' => 'akhir', 'team' => 'INFRA', 'package' => 'infra-rapat', 'name' => 'Penutup', 'after' => ['cek']],
            ['key' => 'samping', 'team' => 'IDS', 'package' => 'ids-telaah', 'name' => 'Cabang lain', 'after' => ['ver']]);
        $v = ServiceVersion::create(['service_id' => $svc->id, 'number' => 2, 'status' => 'published', 'definition' => $def]);
        $svc->update(['active_version_id' => $v->id]);
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));

        return $r;
    }

    private function selesaikan(ServiceRequest $r, string $key, string $email, array $outputs = []): void
    {
        $this->as($email);
        if ($this->st($r, $key)->status === 'ready') {
            $this->e->accept($this->st($r, $key));
            $this->respondAll($r, $key); // formulir "saat tim mulai", bila tugasnya punya
            $this->as($email);
        }
        $this->e->complete($this->st($r, $key), null, 'berhasil', null, $outputs);
    }

    private function langkah(ServiceRequest $r, string $email, string $key): array
    {
        $page = $this->actingAs(User::where('email', $email)->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];

        return collect($page['stages'])->firstWhere('key', $key);
    }

    private function ditolak(callable $fn, string $kunci): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($kunci, $e->errors());

            return;
        }
        $this->fail('Seharusnya ditolak');
    }

    public function test_tulisan_diterima_untuk_hasil_wajib_dan_tidak_bocor_ke_opd(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        $this->as('uji.keamanan@spbe.test');
        $this->e->accept($this->st($r, 'uji_keamanan'));
        $s = $this->st($r, 'uji_keamanan');
        $this->ditolak(fn () => $this->e->complete($s, null, 'berhasil', null, ['laporan' => ['text' => '   ']]), 'outputs.laporan');

        $this->post("/tahap/{$s->id}/complete", ['output_texts' => ['laporan' => 'Belum tersedia, menunggu alat uji.']])->assertSessionHasNoErrors();
        $o = StageOutput::where('request_stage_id', $s->id)->firstOrFail();
        $this->assertSame('Belum tersedia, menunggu alat uji.', $o->text);
        $this->assertFalse($o->official, 'Tulisan saja tidak menjadi lampiran resmi');

        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban'] as $key => $user) {
            $this->selesaikan($r, $key, "{$user}@spbe.test", ['laporan' => ['link' => 'https://contoh.go.id', 'text' => 'Rahasia dapur tim.']]);
        }
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f2.kons'), 'Berita acara', null, 'https://x.go.id', null);
        $this->as('opd.bkd@spbe.test');
        $page = $this->get("/permohonan/{$r->id}")->assertOk();
        $page->assertDontSee('Rahasia dapur tim.')->assertDontSee('menunggu alat uji');
        $this->assertCount(3, collect($page->viewData('page')['props']['results'])->firstWhere('phase', 'f2')['attachments']);
    }

    public function test_dikembalikan_sebelum_mulai_lalu_kiriman_diganti(): void
    {
        $r = $this->mulai();
        $this->selesaikan($r, 'dns', 'infra@spbe.test', ['subdomain_aktif' => UploadedFile::fake()->create('salah.pdf', 5)]);

        $cek = $this->st($r, 'cek');
        $this->as('sandi@spbe.test');
        $this->assertSame('ready', $cek->status);
        $this->post("/tahap/{$cek->id}/send-back", ['target' => 'dns', 'note' => 'Berkasnya keliru'])->assertSessionHasNoErrors();
        $this->assertSame('review', $this->st($r, 'dns')->status);
        $this->post("/tahap/{$this->st($r, 'dns')->id}/resolve-review", ['decision' => 'fixed', 'note' => 'x', 'output_texts' => ['subdomain_aktif' => 'y']])->assertForbidden();

        $this->as('infra@spbe.test');
        $this->post("/tahap/{$this->st($r, 'dns')->id}/resolve-review", ['decision' => 'fixed', 'note' => 'Sudah diganti',
            'outputs' => ['subdomain_aktif' => UploadedFile::fake()->create('benar.pdf', 5)]])->assertSessionHasNoErrors();
        $this->assertNull($this->st($r, 'cek')->notice);

        $kiriman = $this->langkah($r, 'sandi@spbe.test', 'cek')['received'][0]['outputs'];
        $this->assertSame([['benar.pdf', false], ['salah.pdf', true]], array_map(fn ($o) => [$o['file'], $o['replaced']], $kiriman), 'Yang lama tetap tersimpan');

        $this->selesaikan($r, 'cek', 'sandi@spbe.test');
        $this->selesaikan($r, 'akhir', 'infra@spbe.test');
        $this->selesaikan($r, 'samping', 'ids@spbe.test');
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://x.go.id', null);
        $result = Result::where('service_request_id', $r->id)->latest('id')->firstOrFail();
        $this->assertSame(['benar.pdf'], StageOutput::where('result_id', $result->id)->pluck('original_name')->all(), 'Yang diganti tidak ikut hasil akhir');
    }

    private function sampaiAkhir(array $kirimanDns): ServiceRequest
    {
        $r = $this->mulai();
        $this->selesaikan($r, 'dns', 'infra@spbe.test', $kirimanDns);
        foreach (['cek' => 'sandi', 'akhir' => 'infra', 'samping' => 'ids'] as $key => $user) {
            $this->selesaikan($r, $key, "{$user}@spbe.test");
        }

        return $r;
    }

    private function tawaran(ServiceRequest $r): array
    {
        return collect($this->langkah($r, 'verifikasi@spbe.test', 'f1.kons')['actions'])->firstWhere('type', 'consolidate')['attachments'];
    }

    public function test_hasil_akhir_cukup_dengan_lampiran_resmi_tim(): void
    {
        $r = $this->sampaiAkhir(['subdomain_aktif' => UploadedFile::fake()->create('bukti.pdf', 5)]);
        $this->assertSame(['bukti.pdf'], array_column($this->tawaran($r), 'file'));
        $this->post("/tahap/{$this->st($r, 'f1.kons')->id}/consolidate", ['title' => 'Subdomain aktif'])->assertSessionHasNoErrors();

        $this->assertSame('selesai', $r->fresh()->status);
        $opd = $this->actingAs(User::where('email', 'opd.bkd@spbe.test')->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props']['results'];
        $this->assertCount(1, $opd);
        $this->assertSame([null, null, ['bukti.pdf']], [$opd[0]['download'], $opd[0]['link'], array_column($opd[0]['attachments'], 'file')]);
        $this->get($opd[0]['attachments'][0]['download'])->assertOk();

        $path = RequestExport::build($r->fresh(), User::where('email', 'opd.bkd@spbe.test')->firstOrFail());
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertNotFalse($zip->locateName('hasil/01-bukti.pdf'));
        $this->assertStringContainsString('hasil/01-bukti.pdf', $zip->getFromName('ringkasan.html'));
        $zip->close();
        unlink($path);
    }

    public function test_hasil_akhir_ditolak_bila_tim_hanya_mengirim_tulisan_atau_kiriman_biasa(): void
    {
        $r = $this->sampaiAkhir(['subdomain_aktif' => ['text' => 'Sudah aktif'], 'kiriman_lain' => ['link' => 'https://internal.go.id']]);
        $this->assertSame([], $this->tawaran($r));
        $kons = $this->st($r, 'f1.kons');
        $this->post("/tahap/{$kons->id}/consolidate", ['title' => 'Hasil'])->assertSessionHasErrors('file');
        $this->assertSame(['ready', 0], [$this->st($r, 'f1.kons')->status, $r->results()->count()]);
        $this->post("/tahap/{$kons->id}/consolidate", ['title' => 'Hasil', 'link' => 'https://x.go.id'])->assertSessionHasNoErrors();
        $this->assertSame(0, StageOutput::where('service_request_id', $r->id)->whereNotNull('result_id')->count(), 'Tulisan tidak ikut ke OPD');
    }

    public function test_kiriman_terbawa_sepanjang_jalur_bukan_cabang_lain(): void
    {
        $r = $this->mulai();
        $this->selesaikan($r, 'samping', 'ids@spbe.test', ['kiriman_lain' => ['text' => 'Dari cabang lain']]);
        $this->selesaikan($r, 'dns', 'infra@spbe.test', ['kiriman_lain' => ['text' => 'Dari dns']]);
        $this->selesaikan($r, 'cek', 'sandi@spbe.test', ['kiriman_lain' => ['text' => 'Dari cek']]);

        $this->assertSame(['cek', 'dns'], array_column($this->langkah($r, 'infra@spbe.test', 'akhir')['received'], 'key'), 'Terdekat lebih dulu, tanpa cabang lain');
        $this->assertEqualsCanonicalizing(['cek', 'dns', 'samping'], array_column($this->langkah($r, 'verifikasi@spbe.test', 'f1.kons')['received'], 'key'));
        $this->assertSame([], $this->langkah($r, 'opd.bkd@spbe.test', 'akhir')['received']);
    }

    public function test_dikembalikan_ke_opd_sebelum_mulai(): void
    {
        $r = $this->mulai();
        $this->selesaikan($r, 'dns', 'infra@spbe.test');
        $cek = $this->st($r, 'cek');
        $this->as('sandi@spbe.test');
        $this->post("/tahap/{$cek->id}/send-back", ['target' => '@opd', 'note' => 'NIP pada SK tidak terbaca'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $this->st($r, 'cek')->status, 'Belum dianggap mulai');

        $this->respondAll($r, 'cek');
        $this->assertContains('Pesan dari '.$cek->team->name.': NIP pada SK tidak terbaca', array_column($this->langkah($r, 'sandi@spbe.test', 'cek')['inputs'], 'card'));
        $this->as('sandi@spbe.test');
        $this->e->accept($this->st($r, 'cek'));
    }

    public function test_verifikasi_akhir_mengembalikan_ke_tim_dan_menunggu(): void
    {
        $r = $this->mulai();
        foreach (['dns' => 'infra', 'cek' => 'sandi', 'akhir' => 'infra', 'samping' => 'ids'] as $key => $user) {
            $this->selesaikan($r, $key, "{$user}@spbe.test");
        }
        $this->as('verifikasi@spbe.test');
        $kirim = fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://x.go.id', null);
        $this->ditolak(fn () => $this->e->sendBack($this->st($r, 'f1.kons'), 'f1.ver', 'x'), 'target');
        $this->e->sendBack($this->st($r, 'f1.kons'), 'cek', 'Nama pejabat keliru');
        $this->ditolak($kirim, 'stage');

        $this->as('sandi@spbe.test');
        $this->e->resolveReview($this->st($r, 'cek'), 'fixed', 'Sudah dibetulkan', ['kiriman_lain' => ['text' => 'Nama sudah benar']]);
        $this->as('verifikasi@spbe.test');
        $kirim();
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_wajib_mengirim_bila_tim_berikutnya_punya_syarat(): void
    {
        Package::where('code', 'sandi-tte')->update(['requirements' => 'Subdomain sudah aktif']);
        $r = $this->mulai();
        $dns = $this->st($r, 'dns');
        $aksi = fn () => collect($this->langkah($r, 'infra@spbe.test', 'dns')['actions'])->firstWhere('type', 'complete');
        $this->assertSame([['name' => 'Cek sertifikat', 'team' => $this->st($r, 'cek')->team->name, 'requirements' => 'Subdomain sudah aktif']], $aksi()['next'], 'Syarat cabang lain tidak ikut');

        $this->as('infra@spbe.test');
        $this->post("/tahap/{$dns->id}/complete", ['note' => ' '])->assertSessionHasErrors('handover');
        $this->assertSame('in_progress', $this->st($r, 'dns')->status);
        $this->post("/tahap/{$dns->id}/complete", ['output_texts' => ['kiriman_lain' => 'Sudah aktif sejak pagi']])->assertSessionHasNoErrors();
        $this->assertSame('done', $this->st($r, 'dns')->status);

        $this->assertSame('Subdomain sudah aktif', $this->langkah($r, 'sandi@spbe.test', 'cek')['texts']['requirements']);
        $this->assertNull($this->langkah($r, 'opd.bkd@spbe.test', 'cek')['texts'], 'OPD tidak membaca tulisan tugas');
        $this->selesaikan($r, 'cek', 'sandi@spbe.test'); // "Penutup" tidak punya syarat: boleh tanpa kiriman
    }

    public function test_catatan_dihitung_kiriman_dan_langkah_dilewati_ditembus(): void
    {
        Package::where('code', 'infra-rapat')->update(['requirements' => 'Sertifikat terpasang']);
        $r = $this->mulai();
        $this->st($r, 'cek')->update(['status' => 'skipped']);
        $this->ditolak(fn () => $this->e->complete($this->st($r, 'dns'), null), 'handover');
        $this->e->complete($this->st($r, 'dns'), 'Sertifikat tidak diperlukan');
        $this->assertSame('done', $this->st($r, 'dns')->status);
    }

    public function test_layanan_terbit_memakai_syarat_saat_terbit(): void
    {
        $r = $this->mulai();
        $v = $r->version;
        $v->update(['package_snapshot' => \App\Workflow\PackageSet::take($v->definition)]);
        Package::where('code', 'sandi-tte')->update(['requirements' => 'Syarat baru']);
        $this->e->complete($this->st($r, 'dns'), null);
        $this->assertSame('done', $this->st($r, 'dns')->status);
    }

    /** Uji ulang 29 Des, F8: syarat yang hasilnya sudah dikirim tim lain tidak ditagih lagi, syarat lain tetap. */
    public function test_syarat_yang_sudah_dikirim_tim_lain_tidak_ditagih_lagi(): void
    {
        Package::where('code', 'infra-rapat')->update(['requirements' => "- Subdomain aktif (dari tim lain)\n- Sertifikat terpasang"]);
        $r = $this->mulai();
        $dns = $this->st($r, 'dns');
        $this->selesaikan($r, 'dns', 'infra@spbe.test', ['subdomain_aktif' => ['text' => 'uji.bogor.go.id']]);
        $syarat = fn () => Handover::next($r->fresh(), $this->st($r, 'cek'))[0]['requirements'] ?? null;
        $this->assertSame('- Sertifikat terpasang', $syarat());

        StageOutput::where('request_stage_id', $dns->id)->update(['replaced_at' => now()]);
        $this->assertStringContainsString('Subdomain aktif', $syarat(), 'Kiriman yang sudah diganti tidak dihitung');
        StageOutput::where('request_stage_id', $dns->id)->update(['replaced_at' => null]);

        $this->as('sandi@spbe.test');
        $this->e->accept($this->st($r, 'cek'));
        $this->respondAll($r, 'cek');
        $this->as('sandi@spbe.test');
        $this->ditolak(fn () => $this->e->complete($this->st($r, 'cek'), null), 'handover');
        Package::where('code', 'infra-rapat')->update(['requirements' => '- Subdomain aktif (dari tim lain)']);
        $this->e->complete($this->st($r, 'cek'), null);
        $this->assertSame('done', $this->st($r, 'cek')->status);
    }

    /** Uji ulang 29 Des, F2: tim tahu OPD tidak memilih item langkahnya; langkahnya tetap bisa diselesaikan dengan catatan. */
    public function test_tim_melihat_pilihan_yang_tidak_diminta_opd(): void
    {
        $def = Service::where('code', 'SUB')->first()->activeVersion->definition;
        $item = PackageItem::whereHas('package', fn ($q) => $q->where('code', $def['phases'][0]['stages'][0]['package']))->firstOrFail();
        $tanpa = $this->submit('SUB');
        $this->assertSame([$item->name], $this->langkah($tanpa, 'infra@spbe.test', 'dns')['unchosen']);
        $this->assertSame([], $this->langkah($tanpa, 'opd.bkd@spbe.test', 'dns')['unchosen'], 'OPD tidak membaca keterangan tim');

        $dengan = $this->submit('SUB', items: [['package_item_id' => $item->id, 'stage_key' => 'dns', 'data' => []]]);
        $this->assertSame([], $this->langkah($dengan, 'infra@spbe.test', 'dns')['unchosen']);
    }
}
