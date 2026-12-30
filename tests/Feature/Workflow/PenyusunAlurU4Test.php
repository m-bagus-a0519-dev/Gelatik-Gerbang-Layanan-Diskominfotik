<?php

namespace Tests\Feature\Workflow;

use App\Models\Activity;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceVersion;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\PackageSet;

/** U4 & docs/09 (poin 3–6): penyusun gambar alur, validasi bertingkat, opsional tanpa verifikasi, dan izin admin web. */
class PenyusunAlurU4Test extends WorkflowTestCase
{
    private const LATER = ['title' => 'Data uji', 'components' => [
        ['key' => 'tautan', 'type' => 'url', 'label' => 'Tautan aplikasi uji', 'required' => true, 'need' => 'tautan aplikasi uji'],
        ['key' => 'skenario', 'type' => 'note', 'label' => 'Skenario uji', 'required' => true, 'need' => 'skenario uji'],
    ]];

    /** Pemeriksaan berkas → uji terpadu → hasil akhir disusun Tim Verifikasi. */
    private function flow(array $start = [], array $extraNodes = []): array
    {
        return ['nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 0] + $start,
            ['id' => 'v1', 'kind' => 'verif', 'x' => 1, 'y' => 0],
            ['id' => 't1', 'kind' => 'team', 'x' => 2, 'y' => 0, 'team' => 'KIUF', 'package' => 'kiuf-uji-terpadu'],
            ['id' => 'v2', 'kind' => 'verif', 'x' => 3, 'y' => 0],
            ['id' => 'end', 'kind' => 'end', 'x' => 4, 'y' => 0],
            ...$extraNodes,
        ], 'edges' => [['from' => 'start', 'to' => 'v1'], ['from' => 'v1', 'to' => 't1'], ['from' => 't1', 'to' => 'v2']]];
    }

    private function create(): array
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji alur baru'])->assertRedirect();
        $svc = Service::where('name', 'Uji alur baru')->firstOrFail();
        $v = $svc->versions()->first();

        return [$svc, $v, "/penyusun/{$svc->id}/versi/{$v->id}"];
    }

    private function save(string $url, array $flow)
    {
        return $this->put($url, ['definition' => ['flow' => $flow], 'service' => ['name' => 'Uji alur baru']]);
    }

    public function test_layanan_baru_kosong_dan_tidak_bisa_terbit(): void
    {
        [, $v, $url] = $this->create();
        $this->assertSame([], $v->definition['phases']);
        $this->get($url)->assertInertia(fn ($p) => $p->component('Services/FlowBuilder'));
        $this->post("{$url}/terbitkan")->assertSessionHas('error');
        $this->assertSame('draft', $v->fresh()->status);
    }

    /** docs/28 R3: tugas yang punya daftar kebutuhan tidak lagi memunculkan peringatan atau formulir otomatis. */
    public function test_tidak_ada_pertanyaan_otomatis_saat_tim_mulai(): void
    {
        [$svc, $v, $url] = $this->create();
        $res = $this->postJson("{$url}/periksa", ['definition' => ['flow' => $this->flow()]])->assertOk();
        $this->assertSame([], \App\Workflow\DefinitionValidator::errors($res->json('issues')));
        $this->assertStringNotContainsString('Kebutuhan', implode(' ', array_column($res->json('issues'), 'message')));
        $this->save($url, $this->flow())->assertSessionHasNoErrors();
        $this->post("{$url}/terbitkan")->assertSessionHas('success');

        $r = $this->submit($svc->fresh()->code);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('koordinator.kiuf@spbe.test');
        $this->e->accept($this->st($r, 't1'));
        $this->assertSame(0, $r->cards()->where('purpose', 'followup')->count());
    }

    public function test_kiriman_fase_dari_peramban_diabaikan(): void
    {
        [, $v, $url] = $this->create();
        $this->put($url, ['definition' => ['flow' => $this->flow(), 'phases' => [['key' => 'palsu']]], 'service' => ['name' => 'X']]);
        $this->assertSame(['f1'], array_column($v->fresh()->definition['phases'], 'key'));
    }

    public function test_isian_rahasia_tanpa_tim_pembaca_ditolak(): void
    {
        $start = ['form' => ['components' => [['key' => 'akses', 'type' => 'text', 'label' => 'Akun uji', 'secret' => true]]], 'later' => self::LATER];
        $issues = FlowTranslator::run(['flow' => $this->flow($start)])['issues'];
        $this->assertStringContainsString('rahasia', implode(' ', array_column($issues, 'message')));
    }

    public function test_kotak_tanpa_garis_masuk_menahan_terbit(): void
    {
        $flow = $this->flow(['later' => self::LATER], [['id' => 't2', 'kind' => 'team', 'team' => 'PSE', 'package' => 'pse-registrasi']]);
        $issues = FlowTranslator::run(['flow' => $flow])['issues'];
        $this->assertSame('t2', $issues[0]['node']);
    }

    /** docs/28 R0: "tanya saat tim mulai" di draf pindah ke formulir depan dan dicatat; kunci yang sama tidak bertabrakan. */
    public function test_pertanyaan_saat_tim_mulai_pindah_ke_formulir_depan(): void
    {
        $start = ['form' => ['components' => [['key' => 'tautan', 'type' => 'text', 'label' => 'Tautan lain']]], 'later' => self::LATER];
        $run = FlowTranslator::run(['flow' => $this->flow($start)]);
        $node = $run['definition']['flow']['nodes'][0];
        $this->assertArrayNotHasKey('later', $node);
        $this->assertSame(['tautan', 'tautan_2', 'skenario'], array_column($node['form']['components'], 'key'));
        $this->assertSame(['tautan', 'tautan_2', 'skenario'], array_column($run['definition']['phases'][0]['service_cards'][0]['components'], 'key'));
        $this->assertStringContainsString('Tautan aplikasi uji, Skenario uji', $run['definition']['flow']['notes'][0]['text']);
        $this->assertSame($run['definition']['flow'], FlowTranslator::run($run['definition'])['definition']['flow'], 'Dibuka lagi tidak berubah');
    }

    /** Versi terbit yang masih punya formulir "saat tim mulai" tetap berjalan seperti saat terbit. */
    public function test_versi_terbit_lama_tetap_menampilkan_formulir_susulan(): void
    {
        [$svc, $v, $url] = $this->create();
        $this->save($url, $this->flow());
        $this->post("{$url}/terbitkan")->assertSessionHas('success');
        $def = $v->fresh()->definition;
        $i = array_search('t1', array_column($def['phases'][0]['stages'], 'key'), true);
        $def['phases'][0]['stages'][$i]['start_card'] = ['key' => 'f_start_later'] + self::LATER;
        $v->fresh()->update(['definition' => $def]);

        $r = $this->submit($svc->fresh()->code);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('koordinator.kiuf@spbe.test');
        $this->e->accept($this->st($r, 't1'));

        $card = $r->cards()->where('purpose', 'followup')->sole();
        $this->assertSame('Data uji', $card->title);
        $this->respondAll($r, 't1');
        $this->assertSame('responded', $card->fresh()->status);
    }

    /** Poin 3: versi terbit lama tanpa Tim Verifikasi dan berlangkah opsional tetap berjalan; koordinator melewati → langkah berikutnya siap; anggota biasa ditolak. */
    public function test_opsional_tanpa_verifikasi_dilewati_koordinator(): void
    {
        [$svc, $v] = $this->create();
        $flow = ['nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 0],
            ['id' => 't1', 'kind' => 'team', 'x' => 1, 'y' => 0, 'team' => 'KIUF', 'package' => 'kiuf-uji-terpadu', 'optional' => true, 'optional_hint' => 'Bila perlu uji'],
            ['id' => 't2', 'kind' => 'team', 'x' => 2, 'y' => 0, 'team' => 'PSE', 'package' => 'pse-registrasi'],
            ['id' => 'end', 'kind' => 'end', 'x' => 3, 'y' => 0],
        ], 'edges' => [['from' => 'start', 'to' => 't1'], ['from' => 't1', 'to' => 't2']]];
        $def = FlowTranslator::run(['flow' => $flow])['definition'];
        $v->update(['definition' => $def, 'status' => 'published', 'package_snapshot' => PackageSet::take($def)]);
        $svc->update(['active_version_id' => $v->id, 'is_active' => true]);

        $r = $this->submit($svc->fresh()->code);
        $t1 = $this->st($r, 't1');
        $this->assertSame('ready', $t1->status);

        // Anggota biasa tidak boleh melewati langkah opsional.
        $this->as('uji.fungsi@spbe.test');
        $this->post("/tahap/{$t1->id}/lewati", ['reason' => 'Tidak perlu'])->assertForbidden();

        // Koordinator tim KIUF melewati langkah opsional → t2 langsung menjadi ready.
        $this->as('koordinator.kiuf@spbe.test');
        $this->post("/tahap/{$t1->id}/lewati", ['reason' => 'Sudah lulus uji sebelumnya'])->assertRedirect();
        $this->assertSame('skipped', $t1->fresh()->status);
        $this->assertSame('ready', $this->st($r, 't2')->status);
    }

    /** Poin 5: validasi bertingkat — draf tanpa tugas terpilih tetap bisa disimpan dan can_test = true, tetapi ditolak saat terbit. */
    public function test_validasi_bertingkat_draf_dan_uji_jalan(): void
    {
        [, $v, $url] = $this->create();
        $flow = ['nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 0],
            ['id' => 't1', 'kind' => 'team', 'x' => 1, 'y' => 0, 'team' => 'PSE', 'package' => ''],
            ['id' => 'end', 'kind' => 'end', 'x' => 2, 'y' => 0],
        ], 'edges' => [['from' => 'start', 'to' => 't1']]];

        $res = $this->postJson("{$url}/periksa", ['definition' => ['flow' => $flow]])->assertOk();
        $this->assertTrue($res->json('can_test'));
        $this->save($url, $flow)->assertSessionHasNoErrors();
        $this->post("{$url}/terbitkan")->assertSessionHas('error');
        $this->assertSame('draft', $v->fresh()->status);
    }

    /** Poin 6: admin website boleh mengubah tugas tim atas nama tim dan tercatat di jejak audit. */
    public function test_admin_web_boleh_ubah_tugas_tim_dan_tercatat_audit(): void
    {
        $pkg = Package::where('code', 'pse-registrasi')->firstOrFail();
        $this->as('adminweb@spbe.test');
        $this->put("/paket/{$pkg->id}", ['name' => $pkg->name, 'description' => 'Diperbarui admin web', 'is_active' => true])
            ->assertRedirect();
        $log = Activity::where('action', 'package_updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('admin website', $log->description);
    }

    /** Poin 2: Tim Verifikasi di antara Tim A dan Tim B terbit dan berjalan sebagai tahap tim biasa. */
    public function test_verifikasi_di_tengah_berjalan_sebagai_tahap_tim(): void
    {
        [$svc, , $url] = $this->create();
        $flow = ['nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 0],
            ['id' => 't1', 'kind' => 'team', 'x' => 1, 'y' => 0, 'team' => 'PSE', 'package' => 'pse-registrasi'],
            ['id' => 'v1', 'kind' => 'verif', 'x' => 2, 'y' => 0, 'package' => 'ver-berkas'],
            ['id' => 't2', 'kind' => 'team', 'x' => 3, 'y' => 0, 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain'],
            ['id' => 'awal', 'kind' => 'verif'], ['id' => 'akhir', 'kind' => 'verif'],
            ['id' => 'end', 'kind' => 'end', 'x' => 4, 'y' => 0],
        ], 'edges' => [['from' => 'start', 'to' => 'awal'], ['from' => 'awal', 'to' => 't1'], ['from' => 't1', 'to' => 'v1'], ['from' => 'v1', 'to' => 't2'], ['from' => 't2', 'to' => 'akhir']]];

        $this->save($url, $flow)->assertSessionHasNoErrors();
        $this->post("{$url}/terbitkan")->assertSessionHas('success');

        $r = $this->submit($svc->fresh()->code);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->assertSame('ready', $this->st($r, 't1')->status);
        $this->assertSame('waiting', $this->st($r, 'v1')->status);
        $this->assertSame('team', $this->st($r, 'v1')->type);

        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 't1'));
        $this->respondAll($r, 't1');
        $this->as('pse@spbe.test');
        $this->e->complete($this->st($r, 't1'), 'Selesai PSE');

        $this->assertSame('ready', $this->st($r, 'v1')->status);
        $this->as('verifikasi@spbe.test');
        $this->e->accept($this->st($r, 'v1'));
        $this->e->complete($this->st($r, 'v1'), 'Berkas tengah lengkap');

        $this->assertSame('ready', $this->st($r, 't2')->status);
    }

    /** Poin 1: cabang A melewati kotak OPD cabang, cabang B tidak → B selesai lebih dulu, A menunggu kiriman OPD, hasil akhir menunggu keduanya. */
    public function test_kotak_opd_cabang_hanya_menahan_cabangnya(): void
    {
        [$svc, , $url] = $this->create();
        $flow = ['nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 0],
            ['id' => 't1', 'kind' => 'team', 'x' => 1, 'y' => 0, 'team' => 'PSE', 'package' => 'pse-registrasi'],
            ['id' => 'o1', 'kind' => 'opd', 'x' => 2, 'y' => 0, 'title' => 'Konfirmasi cabang A', 'form' => ['components' => [['key' => 'catatan', 'type' => 'text', 'label' => 'Catatan cabang', 'required' => true]]]],
            ['id' => 't2', 'kind' => 'team', 'x' => 3, 'y' => 0, 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain'],
            ['id' => 't3', 'kind' => 'team', 'x' => 1, 'y' => 120, 'team' => 'SANDI', 'package' => 'sandi-tte'],
            ['id' => 'awal', 'kind' => 'verif'], ['id' => 'v_end', 'kind' => 'verif', 'x' => 4, 'y' => 60],
            ['id' => 'end', 'kind' => 'end', 'x' => 5, 'y' => 60],
        ], 'edges' => [
            ['from' => 'start', 'to' => 'awal'], ['from' => 'awal', 'to' => 't1'], ['from' => 't1', 'to' => 'o1'], ['from' => 'o1', 'to' => 't2'], ['from' => 't2', 'to' => 'v_end'],
            ['from' => 'awal', 'to' => 't3'], ['from' => 't3', 'to' => 'v_end'],
        ]];

        $this->save($url, $flow)->assertSessionHasNoErrors();
        $this->post("{$url}/terbitkan")->assertSessionHas('success');

        $r = $this->submit($svc->fresh()->code);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->assertSame('diproses', $r->fresh()->status);
        $this->assertSame('opd', $this->st($r, 'o1')->type);

        // Cabang B (t3) jalan dan selesai lebih dulu tanpa tertahan cabang A.
        $this->as('sandi@spbe.test');
        $this->e->accept($this->st($r, 't3'));
        $this->respondAll($r, 't3');
        $this->as('sandi@spbe.test');
        $this->e->complete($this->st($r, 't3'), 'Cabang B beres');
        $this->assertSame('waiting', $this->st($r, 'f1.kons')->status);

        // Cabang A: t1 selesai → o1 otomatis masuk waiting_opd dan memunculkan kartu opd_stage.
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 't1'));
        $this->respondAll($r, 't1');
        $this->as('pse@spbe.test');
        $this->e->complete($this->st($r, 't1'), 'T1 selesai');
        $this->assertSame('waiting_opd', $this->st($r, 'o1')->status);
        $this->assertSame('diproses', $r->fresh()->status);

        // OPD merespons kartu cabang o1 → o1 selesai, t2 langsung ready.
        $this->respondAll($r, 'o1');
        $this->assertSame('done', $this->st($r, 'o1')->status);
        $this->assertSame('ready', $this->st($r, 't2')->status);

        // t2 selesai → hasil akhir (konsolidasi) menjadi ready.
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 't2'));
        $this->e->complete($this->st($r, 't2'), 'T2 selesai');
        $this->assertSame('ready', $this->st($r, 'f1.kons')->status);
    }
}
