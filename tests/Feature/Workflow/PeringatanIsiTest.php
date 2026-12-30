<?php

namespace Tests\Feature\Workflow;

use App\Workflow\Flow\RequestMatch;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;

/** docs/28 A2, A3, B4: peringatan isi yang terlewat, dan daftar cek Tim Verifikasi. */
class PeringatanIsiTest extends WorkflowTestCase
{
    private function flow(array $components, array $end = []): array
    {
        return ['front_forms' => true, 'nodes' => [
            ['id' => 'start', 'kind' => 'start', 'form' => ['components' => $components]], ['id' => 'v1', 'kind' => 'verif'],
            ['id' => 't1', 'kind' => 'team', 'team' => 'KIUF', 'package' => 'kiuf-uji-terpadu'], ['id' => 'v2', 'kind' => 'verif'],
            ['id' => 'end', 'kind' => 'end'] + $end,
        ], 'edges' => [['from' => 'start', 'to' => 'v1'], ['from' => 'v1', 'to' => 't1'], ['from' => 't1', 'to' => 'v2'], ['from' => 'v2', 'to' => 'end']]];
    }

    /** @return array<string, string> pesan peringatan menurut kotaknya */
    private function warnings(array $flow): array
    {
        $issues = FlowTranslator::run(['flow' => $flow])['issues'];
        $this->assertSame([], DefinitionValidator::errors($issues), 'Peringatan isi tidak menahan terbit');

        return array_column($issues, 'message', 'node');
    }

    public function test_isi_yang_terlewat_diperingatkan_di_kotaknya(): void
    {
        $w = $this->warnings($this->flow([['key' => 'text_1', 'type' => 'text', 'label' => 'Isian singkat']]));
        $this->assertStringContainsString('nama bawaan', $w['start']);
        $this->assertStringContainsString('ditandai untuk diperiksa', $w['v1']);
        $this->assertStringContainsString('Nama hasil', $w['end']);

        $w = $this->warnings($this->flow([['key' => 'c', 'type' => 'choice', 'label' => 'Ruang', 'options' => ['Pilihan 1', 'Pilihan 2']]]));
        $this->assertStringContainsString('pilihan bawaan', $w['start']);
    }

    /** docs/28 N5: pesan menyebut nama tim, bukan kodenya. */
    public function test_kotak_tanpa_tugas_disebut_dengan_nama_tim(): void
    {
        $flow = $this->flow([]);
        $flow['nodes'][2] = ['id' => 't1', 'kind' => 'team', 'team' => 'INFRA-DEP', 'package' => ''];
        $pesan = implode(' | ', array_column(DefinitionValidator::errors(FlowTranslator::run(['flow' => $flow])['issues']), 'message'));
        $this->assertStringContainsString('Kotak tim "Sub Tim Infrastruktur dan Deployment" belum dipilih tugasnya.', $pesan);
        $this->assertStringNotContainsString('INFRA-DEP', $pesan);
    }

    /** docs/28 N1: permintaan tim yang belum dicentang diperingatkan; centangnya lepas bila tim mengubah permintaannya. */
    public function test_permintaan_tim_yang_belum_dicocokkan_diperingatkan(): void
    {
        $tugas = Package::where('code', 'kiuf-uji-terpadu')->firstOrFail();
        $tugas->update(['request_detail' => '- Alamat aplikasi']);
        $flow = $this->flow([['key' => 'tgl', 'type' => 'date', 'label' => 'Tanggal', 'verify' => true]], ['result_label' => 'Hasil uji']);
        $this->assertStringContainsString("({$tugas->name})", $this->warnings($flow)['start']);

        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji pencocokan']);
        $svc = Service::where('name', 'Uji pencocokan')->firstOrFail();
        $url = "/penyusun/{$svc->id}/versi/{$svc->versions()->value('id')}";
        $sidik = fn () => collect($this->get($url)->inertiaProps('teams'))->flatMap(fn ($t) => $t['packages'])->firstWhere('code', $tugas->code)['request_mark'];
        $simpan = fn (array $matched) => $this->put($url, ['definition' => ['flow' => ['matched' => $matched] + $flow], 'service' => ['name' => $svc->name]]);
        $peringatan = fn () => collect($this->get($url)->inertiaProps('issues'))->pluck('message')->filter(fn ($m) => str_contains($m, 'belum dicocokkan'))->count();

        $simpan([$tugas->code => $sidik()])->assertSessionHasNoErrors();
        $this->assertSame(0, $peringatan(), 'Centang tersimpan di draf');
        $tugas->update(['request_detail' => '- Alamat aplikasi baru']);
        $this->assertSame(1, $peringatan(), 'Permintaan berubah, jadi perlu dicocokkan lagi');
        $simpan([$tugas->code => ['bukan tulisan']])->assertSessionHasErrors('definition.flow.matched.'.$tugas->code);
        $this->post("{$url}/terbitkan")->assertSessionHas('success');
    }

    public function test_permintaan_tim_verifikasi_ikut_dicocokkan(): void
    {
        $flow = $this->flow([['key' => 'tgl', 'type' => 'date', 'label' => 'Tanggal', 'verify' => true]], ['result_label' => 'Hasil uji']);
        $this->assertArrayNotHasKey('start', $this->warnings($flow), 'Tanpa tulisan permintaan tidak ada yang dicocokkan');
        Package::where('code', 'ver-berkas')->firstOrFail()->update(['request_detail' => '- Surat permohonan']);
        $this->assertStringContainsString('(Verifikasi berkas)', $this->warnings($flow)['start']);
    }

    /** docs/28 A6: pertanyaan baru kosong dulu. Draf tersimpan, terbit ditahan di kotak yang benar. */
    public function test_pertanyaan_tanpa_tulisan_menahan_terbit_tetapi_draf_tersimpan(): void
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji pertanyaan kosong']);
        $svc = Service::where('name', 'Uji pertanyaan kosong')->firstOrFail();
        $url = "/penyusun/{$svc->id}/versi/{$svc->versions()->value('id')}";
        $flow = $this->flow([['key' => 'text_1', 'type' => 'text', 'label' => '', 'required' => true]]);

        $issues = $this->postJson("{$url}/periksa", ['definition' => ['flow' => $flow]])->assertOk()->json('issues');
        $this->assertSame([['node' => 'start', 'message' => '1 pertanyaan di formulir ini belum ditulis.']], DefinitionValidator::errors($issues));
        $this->put($url, ['definition' => ['flow' => $flow], 'service' => ['name' => $svc->name]])->assertSessionHasNoErrors();
        $this->get($url)->assertOk();
        $this->post("{$url}/terbitkan")->assertSessionHas('error');
        $this->assertNull($svc->fresh()->active_version_id);

        $flow['nodes'][0]['form']['components'][0]['label'] = 'Nama kegiatan';
        $this->put($url, ['definition' => ['flow' => $flow], 'service' => ['name' => $svc->name]])->assertSessionHasNoErrors();
        $this->post("{$url}/terbitkan")->assertSessionHas('success');
    }

    public function test_isi_lengkap_tidak_diperingatkan(): void
    {
        $w = $this->warnings($this->flow([['key' => 'tgl', 'type' => 'date', 'label' => 'Tanggal', 'verify' => true]], ['result_label' => 'Tautan rapat']));
        $this->assertSame([], array_intersect_key($w, array_flip(['start', 'v1', 'end'])));
    }

    public function test_kotak_minta_data_tanpa_pertanyaan_diperingatkan(): void
    {
        $flow = $this->flow([['key' => 'tgl', 'type' => 'date', 'label' => 'Tanggal', 'verify' => true]], ['result_label' => 'Hasil uji']);
        $flow['nodes'][] = ['id' => 'o1', 'kind' => 'opd'];
        $flow['edges'][1] = ['from' => 'v1', 'to' => 'o1'];
        $flow['edges'][] = ['from' => 'o1', 'to' => 't1'];
        $messages = array_column(FlowTranslator::run(['flow' => $flow])['issues'], 'message', 'node');
        $this->assertStringContainsString('belum punya pertanyaan', $messages['o1']);
    }

    public function test_formulir_kosong_diperingatkan_kecuali_opd_memilih_kebutuhan(): void
    {
        $flow = $this->flow([]);
        $this->assertStringContainsString('hanya akan mengisi judul', $this->warnings($flow)['start']);
        $flow['nodes'][2] = ['id' => 't1', 'kind' => 'team', 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain'];
        $this->assertArrayNotHasKey('start', $this->warnings($flow));
    }

    private function langkah(ServiceRequest $r, string $email, string $key): array
    {
        $page = $this->actingAs(User::where('email', $email)->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];

        return collect($page['stages'])->firstWhere('key', $key);
    }

    /** docs/28 A9: kategori yang sudah dipakai ditawarkan sekali saja; milik layanan terhapus tidak ikut. */
    public function test_penyusun_menawarkan_kategori_yang_sudah_ada(): void
    {
        $svc = Service::where('code', 'SUB')->firstOrFail();
        Service::where('code', 'PSE')->firstOrFail()->update(['category' => 'Hanya PSE']);
        $this->as('adminweb@spbe.test');
        $kategori = fn () => $this->get("/penyusun/{$svc->id}/versi/{$svc->active_version_id}")->inertiaProps('categories');
        $ada = $kategori();
        $this->assertContains('Hanya PSE', $ada);
        $this->assertSame(array_values(array_unique($ada)), $ada);
        Service::where('code', 'PSE')->firstOrFail()->delete();
        $this->assertNotContains('Hanya PSE', $kategori());
    }

    public function test_tim_verifikasi_melihat_jawaban_dan_petunjuknya_opd_tidak(): void
    {
        $r = $this->submit('SUB');
        $inputs = $this->langkah($r, 'verifikasi@spbe.test', 'f1.ver')['inputs'];
        $surat = collect($inputs)->flatMap(fn ($g) => $g['components'])->firstWhere('key', 'surat');
        $this->assertTrue($surat['verify']);
        $this->assertStringContainsString('Kepala Perangkat Daerah', $surat['verify_hint']);
        $this->assertSame('a.pdf', $surat['value']['name']);

        $this->assertSame([], $this->langkah($r, 'opd.bkd@spbe.test', 'f1.ver')['inputs']);
        $this->get("/permohonan/{$r->id}")->assertDontSee('perihal sesuai layanan yang diajukan');
    }

    public function test_perbaikan_berkas_ikut_tampil_di_daftar_cek(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Tanda tangan kurang', true);
        $judul = fn () => implode(' | ', array_column($this->langkah($r, 'verifikasi@spbe.test', 'f1.ver')['inputs'], 'card'));
        $this->assertStringNotContainsString('Tanda tangan kurang', $judul());
        $this->respondAll($r);
        $this->assertStringContainsString('Tanda tangan kurang', $judul());
    }

    /** Uji 29 Des, F4: tanpa daftar hasil, Tim Verifikasi mengunggah ulang berkas tim. */
    public function test_tugas_tanpa_daftar_hasil_diperingatkan(): void
    {
        $flow = $this->flow([['key' => 'tgl', 'type' => 'date', 'label' => 'Tanggal', 'verify' => true]], ['result_label' => 'Hasil uji']);
        $this->assertArrayNotHasKey('t1', $this->warnings($flow));
        Package::where('code', 'kiuf-uji-terpadu')->firstOrFail()->update(['outputs' => []]);
        $this->assertStringContainsString('belum punya daftar hasil', $this->warnings($flow)['t1']);
    }

    /** Uji 29 Des, F5: kata kunci disimpan dari penyusun dan sampai ke pencarian katalog. */
    public function test_kata_kunci_layanan_tersimpan_dan_dibatasi(): void
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji kata kunci']);
        $svc = Service::where('name', 'Uji kata kunci')->firstOrFail();
        $url = "/penyusun/{$svc->id}/versi/{$svc->versions()->value('id')}";
        $simpan = fn (string $kata) => $this->put($url, ['definition' => ['flow' => $this->flow([])], 'service' => ['name' => $svc->name, 'keywords' => $kata]]);
        $simpan(str_repeat('a', 301))->assertSessionHasErrors('service.keywords');
        $simpan('zoom, vicon')->assertSessionHasNoErrors();
        $this->assertSame('zoom, vicon', $svc->fresh()->keywords);

        Service::where('code', 'SUB')->update(['keywords' => 'domain, alamat web']);
        $this->as('opd.bkd@spbe.test');
        $this->assertSame('domain, alamat web', collect($this->get('/layanan')->assertOk()->inertiaProps('services'))->firstWhere('code', 'SUB')['keywords']);
    }

    /** Uji 29 Des, F8: larangan menulis kata sandi bukan permintaan kata sandi. */
    public function test_hanya_permintaan_kata_sandi_yang_menahan_terbit(): void
    {
        $tahan = fn (string $label) => str_contains(implode(' ', array_column(DefinitionValidator::errors(FlowTranslator::run(['flow' => $this->flow([
            ['key' => 'akun', 'type' => 'text', 'label' => $label, 'verify' => true]])])['issues']), 'message')), 'meminta kata sandi');
        foreach (['Nama akun uji (tanpa kata sandi)', 'Akun uji, jangan tulis password'] as $label) {
            $this->assertFalse($tahan($label), $label);
        }
        foreach (['Kata sandi akun uji', 'Password (tanpa spasi)', 'Akun tanpa kata sandi, lalu kata sandi cadangan'] as $label) {
            $this->assertTrue($tahan($label), $label);
        }
    }

    /** Uji 29 Des, F2 dan F8: penyusun menyebut isian tiap pilihan, dan perkiraan lama bisa diisi di langkah 1. */
    public function test_penyusun_memuat_isian_pilihan_dan_perkiraan_lama(): void
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji perkiraan']);
        $svc = Service::where('name', 'Uji perkiraan')->firstOrFail();
        $url = "/penyusun/{$svc->id}/versi/{$svc->versions()->value('id')}";
        $this->put($url, ['definition' => ['flow' => $this->flow([])], 'service' => ['name' => $svc->name, 'estimate_label' => '± 2 hari kerja']])->assertSessionHasNoErrors();
        $page = $this->get($url)->assertOk();
        $this->assertSame('± 2 hari kerja', $page->inertiaProps('service')['estimate_label']);
        $pilihan = collect($page->inertiaProps('teams'))->flatMap(fn ($t) => $t['packages'])->firstWhere('code', 'infra-subdomain')['item_list'];
        $this->assertContains('Nama subdomain', $pilihan[0]['asks']);
    }

    /** Uji 30 Des, G3: unggahan wajib di layanan darurat diperingatkan, tidak menahan terbit. */
    public function test_unggahan_wajib_di_layanan_darurat_diperingatkan(): void
    {
        $pesan = fn (array $c, bool $darurat) => implode(' ', array_column(FlowTranslator::run(['flow' => $this->flow([$c + ['key' => 'surat', 'type' => 'upload', 'label' => 'Surat laporan']]) + ['emergency' => $darurat]])['issues'], 'message'));
        $this->assertStringContainsString('laporan darurat tertahan', $pesan(['required' => true], true));
        $this->assertStringNotContainsString('laporan darurat tertahan', $pesan(['required' => false], true));
        $this->assertStringNotContainsString('laporan darurat tertahan', $pesan(['required' => true], false));
    }

    /** Uji 30 Des, G2: permintaan yang semua barisnya ada di formulir tugas tidak diminta dicocokkan lagi. */
    public function test_permintaan_yang_sudah_ditanyakan_formulir_tugas(): void
    {
        $kartu = [['title' => 'Laporan insiden', 'kind' => 'request', 'show_when' => 'submission', 'components' => [['label' => 'Jenis insiden'], ['label' => 'Tanggal kejadian']]]];
        $this->assertSame('Laporan insiden', RequestMatch::askedBy("- Jenis insiden\n- tanggal kejadian", $kartu));
        $this->assertNull(RequestMatch::askedBy("- Jenis insiden\n- Nama pelapor", $kartu), 'Satu baris yang belum ditanyakan tetap diminta');
        $this->assertNull(RequestMatch::askedBy(null, $kartu));
        $this->assertNull(RequestMatch::askedBy('- Jenis insiden', [['show_when' => 'stage_start'] + $kartu[0]]), 'Formulir yang tidak tampil saat mengajukan tidak dihitung');
    }
}
