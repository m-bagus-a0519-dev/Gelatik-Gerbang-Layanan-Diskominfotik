<?php

namespace Tests\Feature\Workflow;

use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Workflow\Definition;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\Flow\LegacyFlow;
use App\Workflow\ItemOffer;

/** Semua layanan disunting di penyusun yang sama: definisi bentuk lama diubah menjadi gambar alur tanpa kehilangan pengaturan. */
class SuntingLayananTest extends WorkflowTestCase
{
    /** Isi layanan yang dirasakan OPD dan tim, tanpa kunci kartu yang memang berganti. */
    private function essence(array $def): array
    {
        $d = new Definition($def);

        return ['mode' => $d->verificationMode(), 'bagian' => array_map(fn ($p) => [
            $p['name'], $p['opened_by'], $p['result_label'] ?? null, $p['closing'] ?? null, $p['on_complete'] ?? null, $p['opening_card'] ?? null, $d->needsVerification($p),
            array_map(fn ($o) => [$o['item']->id, $o['stage']['key']], ItemOffer::forPhase($d, $p)),
            array_merge([], ...array_map(fn ($c) => array_values(array_filter($c['components'], fn ($x) => ! in_array($x['type'], ['heading', 'info'], true))), $p['service_cards'] ?? [])),
            array_map(fn ($s) => [$s['key'], $s['team'], $s['package'], $s['name'], ! empty($s['optional']), $s['optional_hint'] ?? null], [...$p['stages'], ...($p['gap_stages'] ?? [])]),
        ], $def['phases'])];
    }

    public function test_semua_layanan_lama_menjadi_gambar_dengan_isi_yang_sama(): void
    {
        $services = Service::with('versions')->get();
        $this->assertGreaterThanOrEqual(7, $services->count());
        foreach ($services as $s) {
            $old = $s->versions->first()->definition;
            $this->assertFalse(FlowTranslator::isFlow($old));
            $run = FlowTranslator::run(LegacyFlow::convert($old));
            $this->assertSame([], DefinitionValidator::errors($run['issues']), $s->code);
            // Formulir tugas yang dulu muncul saat tim mulai ditambahkan di bawah formulir OPD dan dicatat untuk admin website.
            [$before, $after] = [$this->essence($old), $this->essence($run['definition'])];
            $notes = implode(' ', array_column($run['definition']['flow']['notes'] ?? [], 'text'));
            foreach ($before['bagian'] as $i => $p) {
                foreach (array_splice($after['bagian'][$i][8], count($p[8])) as $added) {
                    $this->assertStringContainsString($added['label'], $notes, $s->code);
                }
            }
            // Tim Verifikasi yang belum ada dipasangkan di awal dan akhir (docs/28 R2), juga dicatat.
            [$first, $last] = [0, count($before['bagian']) - 1];
            if (! $before['bagian'][$first][6]) {
                $this->assertStringContainsString('ditambahkan di awal', $notes, $s->code);
                $before['bagian'][$first][6] = true;
            }
            if ($before['bagian'][$last][3] === 'team') {
                $this->assertStringContainsString('ditambahkan di akhir', $notes, $s->code);
                $before['bagian'][$last][3] = null;
            }
            $this->assertEquals($before, $after, $s->code);
            $this->assertEquals($this->essence($old)['bagian'][$first][6], (new Definition(FlowTranslator::run(LegacyFlow::convert($old, false))['definition']))->needsVerification(FlowTranslator::run(LegacyFlow::convert($old, false))['definition']['phases'][0]), 'Melihat versi terbit: apa adanya');
        }
    }

    public function test_urutan_langkah_isian_penentu_dan_catatan_masa_jeda_terbawa(): void
    {
        $flow = LegacyFlow::convert(Service::where('code', 'APP')->first()->activeVersion->definition);
        $def = FlowTranslator::run($flow)['definition'];
        $stages = collect($def['phases'])->flatMap(fn ($p) => $p['stages'])->keyBy('key');
        $this->assertSame(['telaah_data'], $stages['akses_data']['after']);
        $this->assertSame(['registrasi_pse'], $stages['integrasi']['after']);
        $this->assertSame('serah_terima.hosting', $stages['deployment']['optional_field']);
        $this->assertEqualsCanonicalizing(['start', 'akses_data'], array_column($flow['flow']['notes'], 'node'));
        $this->assertSame($flow, LegacyFlow::convert($flow), 'Yang sudah gambar tidak diubah lagi');
    }

    public function test_tombol_edit_membuat_draf_gambar_tanpa_menyentuh_versi_terbit(): void
    {
        $svc = Service::where('code', 'INS')->first();
        $before = $svc->activeVersion->getRawOriginal('definition');
        $this->as('adminweb@spbe.test');
        $this->post("/penyusun/{$svc->id}/ubah")->assertRedirect();
        $draft = $svc->versions()->where('status', 'draft')->sole();
        $this->assertTrue($draft->definition['flow']['emergency']);
        $this->assertSame('auto', $draft->definition['verification_mode']);
        $this->get("/penyusun/{$svc->id}/versi/{$draft->id}")->assertInertia(fn ($p) => $p->component('Services/FlowBuilder'));

        $this->post("/penyusun/{$svc->id}/ubah")->assertRedirect("/penyusun/{$svc->id}/versi/{$draft->id}");
        $this->assertSame(1, $svc->versions()->where('status', 'draft')->count());

        // Melihat versi terbit menampilkan gambarnya, tetapi tidak menyimpannya.
        $this->get("/penyusun/{$svc->id}/versi/{$svc->active_version_id}")->assertInertia(fn ($p) => $p->component('Services/FlowBuilder')->has('version.definition.flow.nodes'));
        $this->assertSame($before, $svc->activeVersion()->first()->getRawOriginal('definition'));

        $this->post("/penyusun/{$svc->id}/versi/{$draft->id}/terbitkan")->assertSessionHas('success');
        $r = $this->submit('INS');
        $this->assertSame('diproses', $r->fresh()->status, 'Layanan darurat tetap langsung diproses');
        $this->assertSame(['ready', 'ready'], [$this->st($r, 'f1.ver')->status, $this->st($r, 'tanggap')->status], 'Diperiksa bersamaan');
    }

    /** Kotak "langsung lanjut": hasil bagian kedua dikirim, lalu bagian ketiga berjalan tanpa menunggu OPD. */
    public function test_lanjut_otomatis_dan_aturan_kotaknya(): void
    {
        $flow = LegacyFlow::convert(Service::where('code', 'APP')->first()->activeVersion->definition);
        $i = collect($flow['flow']['nodes'])->search(fn ($n) => ! empty($n['auto']));
        $this->assertNotFalse($i);
        $this->assertSame('auto', FlowTranslator::run($flow)['definition']['phases'][2]['opened_by']);

        $flow['flow']['nodes'][$i]['form'] = ['title' => 'X', 'components' => [['key' => 'a', 'type' => 'text', 'label' => 'A']]];
        $run = FlowTranslator::run($flow);
        $this->assertSame([], $run['definition']['phases'][2]['service_cards']);
        $this->assertTrue(collect($run['issues'])->contains(fn ($x) => str_contains($x['message'], 'formulirnya tidak ditampilkan')));

        unset($flow['flow']['nodes'][$i]['auto'], $flow['flow']['nodes'][$i]['form']);
        $this->assertSame('opd', FlowTranslator::run($flow)['definition']['phases'][2]['opened_by']);
    }

    /** Bot mengirim isian memakai kunci formulir; mengedit layanan tidak boleh mengubahnya diam-diam. */
    public function test_kunci_formulir_untuk_bot_tidak_berubah(): void
    {
        foreach (Service::with('versions')->get() as $s) {
            $old = $s->versions->first()->definition;
            $new = FlowTranslator::run(LegacyFlow::convert($old))['definition'];
            foreach ($old['phases'] as $i => $p) {
                $this->assertSame($p['service_cards'][0]['key'] ?? null, $new['phases'][$i]['service_cards'][0]['key'] ?? null, $s->code);
            }
        }
    }

    public function test_formulir_gabungan_dicatat_untuk_admin(): void
    {
        $notes = fn ($code) => implode(' ', array_column(LegacyFlow::convert(Service::where('code', $code)->first()->versions->first()->definition)['flow']['notes'] ?? [], 'text'));
        $this->assertSame('', $notes('UKT'), 'Kebutuhan tim dibaca admin di penyusun, bukan pertanyaan otomatis');
        $this->assertStringContainsString('digabung', $notes('APP'));
        $this->assertSame('', $notes('SUB'));
    }

    /** Layanan tiga bagian yang sudah dipindahkan berjalan sampai selesai: langkah opsional, bagian otomatis, dan inventaris. */
    public function test_layanan_tiga_bagian_berjalan_sampai_selesai_setelah_diedit(): void
    {
        $svc = Service::where('code', 'APP')->first();
        $this->as('adminweb@spbe.test');
        $this->post("/penyusun/{$svc->id}/ubah");
        $this->post("/penyusun/{$svc->id}/versi/{$svc->versions()->where('status', 'draft')->sole()->id}/terbitkan")->assertSessionHas('success');
        $r = $this->submit('APP', 'opd.dinkes@spbe.test');

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), ['akses_data']);
        $this->work($r, 'telaah_data', 'ids');
        $this->assertSame('waiting', $this->st($r, 'f1.kons')->status, 'Hasil bagian satu menunggu akses data');
        $this->work($r, 'akses_data', 'ids');
        $this->finish($r, 'f1');
        $this->assertSame('jeda', $r->fresh()->status);
        $this->as('opd.dinkes@spbe.test');
        $this->respondAll($r);

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban', 'uji_keamanan' => 'uji.keamanan'] as $key => $user) {
            $this->work($r, $key, $user);
        }
        $this->finish($r, 'f2');
        $this->assertSame(['f3', 'verifikasi'], [$r->fresh()->current_phase, $r->fresh()->status], 'Bagian tiga langsung berjalan');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f3.ver'), []);
        $this->work($r, 'registrasi_pse', 'pse');
        $this->assertSame('skipped', $this->st($r, 'deployment')->status);
        $this->finish($r, 'f3');
        $this->assertSame('selesai', $r->fresh()->status);
        $this->assertSame(3, $r->results()->count());
    }

    private function work(ServiceRequest $r, string $stage, string $user): void
    {
        $this->as("{$user}@spbe.test");
        $this->e->accept($this->st($r, $stage));
        $this->respondAll($r, $stage);
        $this->as("{$user}@spbe.test");
        $this->e->complete($this->st($r, $stage), null, 'berhasil', 'selesai', $this->outputs($stage));
    }

    private function finish(ServiceRequest $r, string $phase): void
    {
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, "{$phase}.kons"), 'Hasil', null, 'https://contoh.go.id/hasil', null);
    }

    public function test_beberapa_formulir_disatukan_tanpa_kunci_bentrok(): void
    {
        $old = Service::where('code', 'SUB')->first()->activeVersion->definition;
        $old['phases'][0]['service_cards'][] = ['key' => 'kedua', 'title' => 'Formulir kedua', 'description' => null, 'components' => [
            ['key' => 'surat', 'type' => 'toggle', 'label' => 'Punya surat lain'],
            ['key' => 'alasan', 'type' => 'text', 'label' => 'Alasan', 'show_if' => ['key' => 'surat', 'value' => true]],
        ]];
        $form = collect(LegacyFlow::convert($old)['flow']['nodes'])->firstWhere('id', 'start')['form'];
        $keys = array_column($form['components'], 'key');
        $this->assertSame($keys, array_unique($keys));
        $this->assertContains('Formulir kedua', array_column($form['components'], 'label'));
        $this->assertSame('surat_2', collect($form['components'])->firstWhere('key', 'alasan')['show_if']['key']);
    }

    public function test_hapus_draf_hanya_draf_layanan_yang_sudah_terbit(): void
    {
        $svc = Service::where('code', 'SUB')->first();
        $this->as('adminweb@spbe.test');
        $this->delete("/penyusun/{$svc->id}/versi/{$svc->active_version_id}")->assertStatus(422);
        $this->post("/penyusun/{$svc->id}/ubah");
        $draft = $svc->versions()->where('status', 'draft')->sole();
        $other = Service::where('code', 'PSE')->first();
        $this->delete("/penyusun/{$other->id}/versi/{$draft->id}")->assertStatus(422);
        $this->delete("/penyusun/{$svc->id}/versi/{$draft->id}")->assertRedirect('/penyusun');
        $this->assertNull(ServiceVersion::find($draft->id));
        $never = Service::whereNull('active_version_id')->firstOrFail();
        $this->delete("/penyusun/{$never->id}/versi/{$never->versions()->first()->id}")->assertStatus(422);
    }

    public function test_selain_admin_website_ditolak(): void
    {
        $svc = Service::where('code', 'SUB')->first();
        foreach (['verifikasi@spbe.test', 'pimpinan@spbe.test', 'opd.bkd@spbe.test'] as $email) {
            $this->as($email);
            $this->post("/penyusun/{$svc->id}/ubah")->assertForbidden();
            $this->delete("/penyusun/{$svc->id}/versi/{$svc->active_version_id}")->assertForbidden();
        }
        $this->assertSame(0, $svc->versions()->where('status', 'draft')->count());
    }

    public function test_permohonan_berjalan_tetap_memakai_versinya(): void
    {
        $r = $this->submit('SUB');
        $svc = Service::where('code', 'SUB')->first();
        $old = $svc->active_version_id;
        $this->as('adminweb@spbe.test');
        $this->post("/penyusun/{$svc->id}/ubah");
        $draft = $svc->versions()->where('status', 'draft')->sole();
        $this->post("/penyusun/{$svc->id}/versi/{$draft->id}/terbitkan")->assertSessionHas('success');
        $this->assertSame($old, ServiceRequest::find($r->id)->service_version_id);
        $this->assertSame($draft->id, $svc->fresh()->active_version_id);
        $this->assertArrayNotHasKey('notes', $draft->fresh()->definition['flow']);
    }
}
