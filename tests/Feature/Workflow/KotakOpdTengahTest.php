<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Support\ApplyFormPresenter;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\PackageSet;
use App\Workflow\WaitReminders;
use Illuminate\Validation\ValidationException;

/** docs/28 R10: kotak OPD di tengah hanya meminta data; ganti fase dipilih admin; formulir tugas pindah ke formulir depan. */
class KotakOpdTengahTest extends WorkflowTestCase
{
    /** OPD → Tim Verifikasi → DNS → kotak OPD → rapat → hasil akhir Tim Verifikasi. */
    private function flow(array $opd = [], bool $verif = false): array
    {
        $team = fn (string $id, string $team, string $package) => ['id' => $id, 'kind' => 'team', 'team' => $team, 'package' => $package];
        $path = ['start', 'awal', 't1', ...($verif ? ['v0'] : []), 'o1', 't2', 'v1'];

        return ['front_forms' => true, 'nodes' => [
            ['id' => 'start', 'kind' => 'start'], ['id' => 'awal', 'kind' => 'verif'], $team('t1', 'INFRA-DEP', 'infra-subdomain'),
            ...($verif ? [['id' => 'v0', 'kind' => 'verif']] : []),
            ['id' => 'o1', 'kind' => 'opd', 'title' => 'Konfirmasi alamat', 'form' => ['components' => [['key' => 'alamat', 'type' => 'text', 'label' => 'Alamat final', 'required' => true]]]] + $opd,
            $team('t2', 'INFRA-DEP', 'infra-rapat'), ['id' => 'v1', 'kind' => 'verif'], ['id' => 'end', 'kind' => 'end'],
        ], 'edges' => array_map(fn ($a, $b) => ['from' => $a, 'to' => $b], array_slice($path, 0, -1), array_slice($path, 1))];
    }

    private function publish(array $flow): Service
    {
        $svc = Service::where('code', 'SUB')->first();
        $run = FlowTranslator::run(['flow' => $flow]);
        $this->assertSame([], DefinitionValidator::errors($run['issues']));
        $svc->activeVersion->update(['definition' => $run['definition'], 'package_snapshot' => PackageSet::take($run['definition'])]);

        return $svc;
    }

    private function verified(string $code): ServiceRequest
    {
        $r = $this->submit($code);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));

        return $r;
    }

    private function messages(array $flow): string
    {
        return implode(' ', array_column(DefinitionValidator::errors(FlowTranslator::run(['flow' => $flow])['issues']), 'message'));
    }

    private function work(ServiceRequest $r, string $key): void
    {
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, $key));
        $outputs = collect(\App\Workflow\StageOutputs::defs($r->fresh(), $this->st($r, $key)))->where('required', true)->mapWithKeys(fn ($o) => [$o['key'] => 'Isi '.$o['key']])->all();
        $this->e->complete($this->st($r, $key), 'Catatan', 'berhasil', null, $outputs);
    }

    public function test_jalur_tunggal_hanya_menunggu_data_tanpa_menerbitkan_hasil(): void
    {
        $this->publish($this->flow());
        $r = $this->verified('SUB');
        $this->work($r, 't1');

        $this->assertSame(1, $r->phases()->count());
        $this->assertSame(0, $r->results()->count(), 'Tidak ada hasil di tengah jalan');
        $this->assertSame(['waiting_opd', 'waiting'], [$this->st($r, 'o1')->status, $this->st($r, 't2')->status]);
        $this->assertSame(0, $r->outputs()->whereNotNull('result_id')->count(), 'Lampiran resmi belum terbaca OPD');

        $card = CardInstance::where('service_request_id', $r->id)->where('purpose', 'opd_stage')->sole();
        try {
            $this->e->respondCard($card, [], [], user: \App\Models\User::where('opd_id', $r->opd_id)->first());
            $this->fail('Isian wajib kosong harus ditolak');
        } catch (ValidationException) {
            $this->assertSame('waiting_opd', $this->st($r, 'o1')->status);
        }
        $this->respondAll($r, 'o1');
        $this->assertSame('ready', $this->st($r, 't2')->status);
        $this->work($r, 't2');
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://contoh.go.id/hasil', null);
        $this->assertSame(['selesai', 1], [$r->fresh()->status, $r->results()->count()]);
    }

    public function test_katalog_opd_tetap_terbuka_dan_hanya_menyebut_tim(): void
    {
        $this->publish($this->flow());
        $this->as('opd.bkd@spbe.test');
        $this->get('/layanan')->assertOk();

        $sub = collect(ApplyFormPresenter::catalog())->firstWhere('code', 'SUB');
        $this->assertSame([Team::where('code', 'INFRA-DEP')->value('name')], $sub['phases'][0]['teams']);
    }

    public function test_pengembalian_melewati_kotak_opd(): void
    {
        $this->publish($this->flow());
        $r = $this->verified('SUB');
        $this->work($r, 't1');
        $this->respondAll($r, 'o1');

        $this->as('infra@spbe.test');
        $this->assertNotContains('o1', array_column($this->targets($r), 'key'), 'Kotak OPD bukan tujuan; data diminta lagi lewat "OPD pemohon"');
        $this->assertContains('t1', array_column($this->targets($r), 'key'));
        $this->e->sendBack($this->st($r, 't2'), 't1', 'Alamat keliru');
        $this->assertSame('review', $this->st($r, 't1')->status);
        $this->e->resolveReview($this->st($r, 't1'), 'fixed', 'Sudah diganti');
        $this->assertSame(['done', 'done', 'ready'], array_map(fn ($k) => $this->st($r, $k)->status, ['t1', 'o1', 't2']));
    }

    private function targets(ServiceRequest $r): array
    {
        $page = $this->get("/permohonan/{$r->id}")->viewData('page')['props'];
        $stage = collect($page['stages'])->firstWhere('key', 't2');

        return collect($stage['actions'])->firstWhere('type', 'send_back')['targets'] ?? [];
    }

    public function test_ganti_fase_wajib_didahului_tim_verifikasi(): void
    {
        $this->assertStringContainsString('tepat sebelum kotak ini', $this->messages($this->flow(['new_phase' => true])));
        $this->assertStringContainsString('memulai bagian baru', $this->messages($this->flow(['auto' => true])));

        $run = FlowTranslator::run(['flow' => $this->flow(['new_phase' => true], true)]);
        $this->assertSame([], DefinitionValidator::errors($run['issues']));
        $this->assertSame(['submission', 'opd'], array_column($run['definition']['phases'], 'opened_by'));
        $this->assertArrayNotHasKey('closing', $run['definition']['phases'][0]);
    }

    /** Gambar dari aturan lama dikenali dari jumlah fasenya: yang lewat Tim Verifikasi tetap berganti fase, yang lain meminta data. */
    public function test_gambar_lama_disesuaikan_sekali_dan_dicatat(): void
    {
        $two = [['key' => 'f1'], ['key' => 'f2']];
        $kept = FlowTranslator::run(['phases' => $two, 'flow' => $this->flow([], true)])['definition'];
        $this->assertCount(2, $kept['phases']);
        $this->assertTrue(collect($kept['flow']['nodes'])->firstWhere('id', 'o1')['new_phase']);

        $changed = FlowTranslator::run(['phases' => $two, 'flow' => $this->flow()])['definition'];
        $this->assertCount(1, $changed['phases']);
        $this->assertStringContainsString('hanya meminta data', $changed['flow']['notes'][0]['text']);
        $this->assertSame($changed, FlowTranslator::run($changed)['definition'], 'Dibuka lagi tidak berubah');
        $this->assertCount(1, FlowTranslator::run(['flow' => $this->flow([], true)])['definition']['phases'], 'Gambar baru tidak berganti fase sendiri');
    }

    public function test_formulir_tugas_pindah_ke_formulir_depan_hanya_untuk_versi_baru(): void
    {
        $running = $this->submit('PSE');
        $svc = Service::where('code', 'PSE')->first();
        $this->as('adminweb@spbe.test');
        $this->post("/penyusun/{$svc->id}/ubah");
        $draft = $svc->versions()->where('status', 'draft')->sole();
        $this->assertStringContainsString('Dulu muncul sendiri', $draft->definition['flow']['notes'][0]['text']);
        $keys = array_column($draft->definition['phases'][0]['service_cards'][0]['components'], 'key');
        $this->assertContains('kategori', $keys);
        $this->assertSame($keys, array_unique($keys));
        // Simpan ulang dari penyusun tidak menambahkannya dua kali.
        $this->put("/penyusun/{$svc->id}/versi/{$draft->id}", ['definition' => ['flow' => $draft->definition['flow']], 'service' => ['name' => $svc->name]])->assertSessionHasNoErrors();
        $this->assertSame($keys, array_column($draft->fresh()->definition['phases'][0]['service_cards'][0]['components'], 'key'));
        $this->post("/penyusun/{$svc->id}/versi/{$draft->id}/terbitkan")->assertSessionHas('success');

        foreach ([[$running, 1], [$this->submit('PSE'), 0]] as [$r, $cards]) {
            $this->as('verifikasi@spbe.test');
            $this->e->verify($this->st($r, 'f1.ver'));
            $this->as('pse@spbe.test');
            $this->e->accept($this->st($r, 'registrasi_pse'));
            $this->assertSame($cards, CardInstance::where('service_request_id', $r->id)->where('title', 'Data PSE')->count());
        }
    }

    public function test_opd_diingatkan_berkala_lalu_tim_verifikasi_diberi_tahu(): void
    {
        $this->publish($this->flow(['wait' => ['remind_days' => 3, 'deadline_days' => 6]]));
        $r = $this->verified('SUB');
        $this->work($r, 't1');
        $log = fn () => \App\Models\Activity::where('service_request_id', $r->id)->where('action', 'wait_overdue')->count();
        $counts = [];
        foreach (range(1, 7) as $day) {
            $this->travel(1)->days();
            $counts[$day] = [WaitReminders::run()['reminded'] > 0, $log()];
        }
        $this->assertSame([3], array_keys(array_filter($counts, fn ($c) => $c[0])));
        $this->assertSame([0, 1, 1], [$counts[5][1], $counts[6][1], $counts[7][1]]);
    }
}
