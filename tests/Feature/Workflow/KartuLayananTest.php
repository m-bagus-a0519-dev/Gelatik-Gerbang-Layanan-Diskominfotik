<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\CatalogApp;
use App\Models\PackageItem;
use App\Models\RequestItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\RequestExport;
use App\Workflow\DefinitionValidator;
use App\Workflow\ServiceCards;
use Illuminate\Http\UploadedFile;

/**
 * Tahap B1: kartu layanan (milik versi layanan), isian baku yang menutup kartu paket, item per fase,
 * isian rahasia, komponen tampilan, dan batas jenis berkas per isian.
 */
class KartuLayananTest extends WorkflowTestCase
{
    private function itemId(string $name): int
    {
        return PackageItem::where('name', $name)->value('id');
    }

    /** Sampai fase 2 Pengembangan aplikasi terbuka dan keempat uji siap. */
    private function appAtTesting(): ServiceRequest
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));

        return $r->fresh();
    }

    private function inputs(ServiceRequest $r, string $email, string $stageKey): array
    {
        $page = $this->actingAs(User::where('email', $email)->first())->get("/permohonan/{$r->id}")->assertOk()->viewData('page');

        return collect(collect($page['props']['stages'])->firstWhere('key', $stageKey)['inputs'] ?? [])->flatMap(fn ($g) => $g['components'])->keyBy('key')->all();
    }

    public function test_pengajuan_mengisi_kartu_layanan_dan_kartu_paket_tertutup_tidak_muncul(): void
    {
        $r = $this->appAtTesting();
        $this->assertSame(3, CardInstance::where('service_request_id', $r->id)->where('purpose', 'service')->count(), 'Surat, persiapan, serah terima');
        $this->as('uji.fungsi@spbe.test');
        $this->e->accept($this->st($r, 'uji_fungsi'));
        $this->assertSame('in_progress', $this->st($r, 'uji_fungsi')->status);
        $this->assertSame(0, CardInstance::where('service_request_id', $r->id)->where('title', 'Akses lingkungan uji')->count(), 'S-6: OPD tidak mengisi ulang');
    }

    public function test_formulir_mulai_dari_surat_permohonan_dan_menolak_jenis_berkas_salah(): void
    {
        $opd = User::where('email', 'opd.bappeda@spbe.test')->first();
        $page = $this->actingAs($opd)->get('/layanan/SUB/ajukan')->assertOk()->viewData('page');
        $this->assertSame('s_surat', $page['props']['cards'][0]['id'], 'Kartu layanan surat permohonan tampil pertama');
        $this->assertSame($opd->name, collect($page['props']['cards'][0]['components'])->firstWhere('key', 'kontak')['initial'], 'Isian otomatis nama pengaju');
        $this->assertArrayNotHasKey('verify_hint', $page['props']['cards'][0]['components'][0], 'Petunjuk verifikasi tidak dikirim ke OPD');

        $this->post('/layanan/SUB/ajukan', [
            'title' => 'Berkas salah', 'cards' => ['s_surat' => ['ringkasan' => 'x']],
            'files' => ['s_surat' => ['surat' => UploadedFile::fake()->create('surat.docx', 5)]],
        ])->assertSessionHasErrors('cards.s_surat.surat');
        $this->post('/layanan/SUB/ajukan', ['title' => 'Tanpa surat', 'cards' => ['s_surat' => ['ringkasan' => 'x']]])->assertSessionHasErrors('cards.s_surat.surat');
        $this->assertSame(0, ServiceRequest::whereIn('title', ['Berkas salah', 'Tanpa surat'])->count());
    }

    public function test_item_hanya_ditawarkan_di_fasenya(): void
    {
        $opd = User::where('email', 'opd.bkd@spbe.test')->first();
        $page = $this->actingAs($opd)->get('/layanan/APP/ajukan')->viewData('page');
        $offered = collect($page['props']['itemGroups'])->flatMap(fn ($g) => collect($g['items'])->pluck('name'))->all();
        $this->assertContains('Data dari katalog', $offered);
        $this->assertNotContains('Integrasi API', $offered, 'Item integrasi fase 3 tidak ditanyakan saat pengajuan');

        $this->post('/layanan/APP/ajukan', [
            'title' => 'Item salah fase', 'items' => [['package_item_id' => $this->itemId('Integrasi API'), 'stage_key' => 'integrasi', 'data' => ['tujuan' => 'SIMPEG']]],
            'cards' => [], 'files' => [],
        ])->assertSessionHasErrors('items.0');
    }

    public function test_kartu_pembuka_fase_menerima_item_yang_ditawarkan(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $u = User::where('opd_id', $r->opd_id)->first();
        foreach (CardInstance::where('service_request_id', $r->id)->where('purpose', 'service')->where('status', 'open')->get() as $ci) {
            $this->actingAs($u);
            $this->e->respondCard($ci, ...$this->answers($ci), user: $u);
        }
        $opening = CardInstance::where('service_request_id', $r->id)->where('purpose', 'opening')->firstOrFail();
        $page = $this->actingAs($u)->get("/permohonan/{$r->id}")->viewData('page');
        $offer = collect($page['props']['cards'])->firstWhere('id', $opening->id)['offer'];
        $this->assertSame(['Integrasi API'], collect($offer['groups'])->flatMap(fn ($g) => collect($g['items'])->pluck('name'))->all());

        $this->post("/kartu/{$opening->id}/respons", ['values' => [], 'items' => [['package_item_id' => $this->itemId('Data dari katalog'), 'stage_key' => 'telaah_data', 'data' => []]]])
            ->assertSessionHasErrors('items.0');
        $this->post("/kartu/{$opening->id}/respons", ['values' => [], 'items' => [['package_item_id' => $this->itemId('Integrasi API'), 'stage_key' => 'integrasi', 'data' => ['tujuan' => 'SIMPEG']]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('verifikasi', $r->fresh()->status, 'Fase 2 terbuka');
        $this->assertSame(1, RequestItem::where('service_request_id', $r->id)->where('stage_key', 'integrasi')->count());
    }

    public function test_isian_rahasia_hanya_untuk_tim_penerima_dan_hilang_setelah_tahap_selesai(): void
    {
        $r = $this->appAtTesting();
        $this->assertSame('jawab', $this->inputs($r, 'uji.fungsi@spbe.test', 'uji_fungsi')['sandi']['value'], 'Sub-tim uji membaca kata sandi');
        $page = $this->actingAs(User::where('email', 'ids@spbe.test')->first())->get("/permohonan/{$r->id}")->viewData('page');
        $sandi = collect(collect($page['props']['cards'])->firstWhere('title', 'Dokumen serah terima aplikasi')['components'])->firstWhere('key', 'sandi');
        $this->assertNull($sandi['value']);
        $this->assertSame('restricted', $sandi['hidden'], 'Tim lain tidak membaca kata sandi');
        $this->assertNotContains('jawab', collect(\App\Models\Activity::where('service_request_id', $r->id)->pluck('description'))->all());

        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban', 'uji_keamanan' => 'uji.keamanan'] as $key => $user) {
            $this->as("{$user}@spbe.test");
            $this->e->accept($this->st($r, $key));
            $this->e->complete($this->st($r, $key), null, 'berhasil', 'lolos', $this->outputs($key));
        }
        $this->assertSame('expired', $this->inputs($r, 'uji.fungsi@spbe.test', 'uji_fungsi')['sandi']['hidden'], 'Disembunyikan setelah semua uji selesai');
    }

    public function test_isian_rahasia_tidak_ikut_ekspor(): void
    {
        $r = $this->appAtTesting();
        $zip = new \ZipArchive;
        $zip->open(RequestExport::build($r, User::where('email', 'uji.fungsi@spbe.test')->first()));
        $html = $zip->getFromName('ringkasan.html');
        $this->assertStringContainsString('Rahasia, tidak disertakan', $html);
    }

    public function test_tim_penerima_melihat_masukan_dari_kartu_layanan(): void
    {
        $r = $this->appAtTesting();
        $inputs = $this->inputs($r, 'uji.keamanan@spbe.test', 'uji_keamanan');
        $this->assertArrayHasKey('izin', $inputs);
        $this->assertArrayHasKey('repo', $inputs);
        $this->assertArrayNotHasKey('manual', $inputs, 'Manual hanya untuk uji fungsi');
        $opdPage = $this->actingAs(User::where('opd_id', $r->opd_id)->first())->get("/permohonan/{$r->id}")->viewData('page');
        $this->assertSame([], collect($opdPage['props']['stages'])->firstWhere('key', 'uji_keamanan')['inputs']);
    }

    public function test_tutup_kartu_isian_baku(): void
    {
        $comps = [['key' => 'a', 'type' => 'text', 'required' => true, 'field' => 'akun_uji'], ['key' => 'b', 'type' => 'text', 'required' => false]];
        $this->assertTrue(ServiceCards::covers(['akun_uji'], $comps));
        $this->assertFalse(ServiceCards::covers([], $comps));
        $this->assertFalse(ServiceCards::covers(['akun_uji'], [...$comps, ['key' => 'c', 'type' => 'upload', 'required' => true]]));
        $this->assertFalse(ServiceCards::covers(['akun_uji'], [['key' => 'h', 'type' => 'heading']]), 'Kartu tanpa isian tidak tertutup');
    }

    public function test_pemeriksaan_kartu_layanan_sebelum_terbit(): void
    {
        $def = Service::where('code', 'APP')->first()->activeVersion->definition;
        $this->assertSame([], DefinitionValidator::errors((new DefinitionValidator)->validate($def)), 'Contoh bawaan lolos');

        $bad = $def;
        $bad['phases'][2]['service_cards'] = [['key' => 'x', 'title' => 'Salah tempat', 'components' => [['key' => 'a', 'type' => 'text', 'label' => 'A']]]];
        $bad['phases'][1]['service_cards'][0]['components'][] = ['key' => 'pw', 'type' => 'text', 'label' => 'Password server'];
        $bad['phases'][1]['service_cards'][0]['components'][] = ['key' => 'z', 'type' => 'text', 'label' => 'Z', 'recipients' => ['SANDI']];
        $msgs = array_column(DefinitionValidator::errors((new DefinitionValidator)->validate($bad)), 'message');
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'dibuka otomatis')));
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'Tandai sebagai rahasia')));
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'tidak punya langkah di alur ini (SANDI)')));

        $warn = $def;
        $warn['phases'][1]['service_cards'][0]['components'] = array_values(array_filter($warn['phases'][1]['service_cards'][0]['components'], fn ($c) => $c['key'] !== 'skenario'));
        $issues = (new DefinitionValidator)->validate($warn);
        $this->assertSame([], DefinitionValidator::errors($issues), 'Peringatan tidak menahan terbit');
        $this->assertTrue(collect($issues)->contains(fn ($i) => ($i['level'] ?? '') === 'warning' && str_contains($i['message'], 'Akses lingkungan uji')));
    }

    public function test_penyusun_menyimpan_kartu_layanan_utuh(): void
    {
        $svc = Service::where('code', 'APP')->first();
        $admin = User::where('email', 'adminweb@spbe.test')->first();
        $this->actingAs($admin)->post("/penyusun/{$svc->id}/versi/{$svc->active_version_id}/draf");
        $draft = $svc->versions()->where('status', 'draft')->firstOrFail();
        $this->actingAs($admin)->put("/penyusun/{$svc->id}/versi/{$draft->id}", ['definition' => $draft->definition, 'layout' => null, 'service' => ['name' => $svc->name]])
            ->assertSessionHasNoErrors();
        [$old, $new] = [$svc->activeVersion->definition['phases'][1]['service_cards'], $draft->fresh()->definition['phases'][1]['service_cards']];
        $new[0]['components'] = array_slice($new[0]['components'], 0, count($old[0]['components'])); // sisanya dari formulir tugas tim
        $this->assertSame($old, $new);

        $broken = $draft->definition;
        $broken['flow']['nodes'][0]['form']['components'][0]['accept'] = ['EXE'];
        $this->actingAs($admin)->put("/penyusun/{$svc->id}/versi/{$draft->id}", ['definition' => $broken, 'service' => ['name' => $svc->name]])
            ->assertSessionHasErrors('definition.flow.nodes.0.form.components.0.accept.0');
    }

    public function test_sumber_katalog_aplikasi_opd(): void
    {
        $item = PackageItem::where('name', 'Data dari katalog')->first();
        $item->update(['catalog_source' => 'aplikasi_opd']);
        // Layanan terbit memakai salinan paket saat terbit; terbitkan ulang salinannya agar perubahan item berlaku.
        $v = Service::where('code', 'APP')->first()->activeVersion;
        $v->update(['package_snapshot' => \App\Workflow\PackageSet::take($v->definition)]);
        $opd = User::where('email', 'opd.bkd@spbe.test')->first();
        $page = $this->actingAs($opd)->get('/layanan/APP/ajukan')->viewData('page');
        $list = $page['props']['catalogs']['aplikasi_opd'];
        $this->assertNotEmpty($list);
        $this->assertSame([$opd->opd->name], collect($list)->pluck('opd')->unique()->values()->all());

        $other = CatalogApp::where('opd_name', '!=', $opd->opd->name)->first();
        $this->post('/layanan/APP/ajukan', [
            'title' => 'Katalog OPD lain', 'items' => [['package_item_id' => $item->id, 'stage_key' => 'telaah_data', 'data' => ['catalog_app_id' => $other->id, 'keperluan' => 'x']]],
        ])->assertSessionHasErrors('items.0.catalog_app_id');
    }

    public function test_tanpa_sakelar_penerima_isian_semua_tim_alur_membaca_isian(): void
    {
        \App\Models\FeatureSwitch::where('key', 'penerima_isian')->first()->update(['status' => 'inactive']);
        $r = $this->appAtTesting();
        $this->assertArrayHasKey('manual', $this->inputs($r, 'uji.keamanan@spbe.test', 'uji_keamanan'), 'Penerima tidak dibatasi');
    }
}
