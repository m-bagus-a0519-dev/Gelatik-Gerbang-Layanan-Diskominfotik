<?php

namespace Tests\Feature\Workflow;

use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\ApplyFormPresenter;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\TitleQuestion;

/** docs/28 B3, B5, B7: formulir pengajuan, tindakan tim, status, dan Beranda saat layanan dipakai. */
class PemakaianLayananTest extends WorkflowTestCase
{
    private const RAPAT = ['judul' => 'Rakor SPBE', 'tanggal' => '2026-12-20', 'jam' => '09.00–11.00 WIB', 'peserta' => '40', 'rekam' => '0'];

    private function ajukan(array $rapat, array $lain = [])
    {
        $this->as('opd.bkd@spbe.test');

        return $this->post('/layanan/RPT/ajukan', $lain + ['cards' => ['s_rapat' => $rapat]]);
    }

    private function tindakan(ServiceRequest $r, string $key): array
    {
        $stages = $this->get("/permohonan/{$r->id}")->inertiaProps('stages');

        return array_column(collect($stages)->firstWhere('key', $key)['actions'], 'type');
    }

    public function test_judul_diambil_dari_jawaban_yang_ditandai(): void
    {
        $this->ajukan(self::RAPAT)->assertSessionHasNoErrors();
        $this->assertSame('Rakor SPBE', ServiceRequest::latest('id')->first()->title);

        $this->ajukan(['judul' => str_repeat('a', 300)] + self::RAPAT)->assertSessionHasNoErrors();
        $this->assertSame(TitleQuestion::MAX, mb_strlen(ServiceRequest::latest('id')->first()->title));

        $this->ajukan(self::RAPAT, ['title' => 'Judul sendiri'])->assertSessionHasNoErrors();
        $this->assertSame('Judul sendiri', ServiceRequest::latest('id')->first()->title);
    }

    public function test_jawaban_judul_kosong_ditolak_di_pertanyaannya(): void
    {
        $n = ServiceRequest::count();
        $this->ajukan(['judul' => ' '] + self::RAPAT)->assertSessionHasErrors('cards.s_rapat.judul');
        $this->ajukan(['judul' => ['x']] + self::RAPAT)->assertSessionHasErrors('cards.s_rapat.judul');
        $this->assertSame($n, ServiceRequest::count());
    }

    public function test_tanpa_pertanyaan_judul_kolom_judul_tetap_wajib(): void
    {
        $this->as('opd.bkd@spbe.test');
        $this->post('/layanan/SUB/ajukan', ['cards' => ['s_surat' => ['ringkasan' => 'x']]])->assertSessionHasErrors('title');
        $form = fn (string $code) => ApplyFormPresenter::form(Service::where('code', $code)->firstOrFail())['service']['title_from'];
        $this->assertNull($form('SUB'));
        $this->assertSame(['card' => 's_rapat', 'key' => 'judul'], $form('RPT'));
    }

    public function test_pertanyaan_rahasia_bersyarat_atau_tidak_wajib_tidak_menjadi_judul(): void
    {
        $c = ['key' => 'k', 'type' => 'text', 'label' => 'Nama', 'required' => true, 'as_title' => true];
        $this->assertTrue(TitleQuestion::usable($c));
        foreach ([['required' => false], ['secret' => true], ['show_if' => ['key' => 'x', 'value' => true]], ['type' => 'note'], ['as_title' => false]] as $beda) {
            $this->assertFalse(TitleQuestion::usable($beda + $c), json_encode($beda));
        }

        $issues = FlowTranslator::run(['flow' => ['front_forms' => true, 'nodes' => [
            ['id' => 'start', 'kind' => 'start', 'form' => ['components' => [['required' => false] + $c]]], ['id' => 'v1', 'kind' => 'verif'],
            ['id' => 't1', 'kind' => 'team', 'team' => 'KIUF', 'package' => 'kiuf-uji-terpadu'], ['id' => 'v2', 'kind' => 'verif'], ['id' => 'end', 'kind' => 'end'],
        ], 'edges' => [['from' => 'start', 'to' => 'v1'], ['from' => 'v1', 'to' => 't1'], ['from' => 't1', 'to' => 'v2'], ['from' => 'v2', 'to' => 'end']]]])['issues'];
        $this->assertSame([], DefinitionValidator::errors($issues));
        $this->assertTrue(collect($issues)->contains(fn ($i) => $i['node'] === 'start' && str_contains($i['message'], 'menjadi judul permohonan')));
    }

    public function test_kirim_formulir_hanya_ditawarkan_bila_tugasnya_punya_formulir(): void
    {
        $r = $this->submit('RPT');
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'siapkan'));
        $set = $this->st($r, 'siapkan')->package->cards()->whereIn('show_when', ['manual', 'stage_start']);
        $this->assertSame(0, $set->count(), 'Prasyarat: tugas rapat tidak punya formulir tambahan');
        $aksi = $this->tindakan($r, 'siapkan');
        $this->assertContains('message', $aksi);
        $this->assertNotContains('show_card', $aksi);
    }

    public function test_status_menunggu_opd_hanya_bila_semua_langkah_aktif_menunggu(): void
    {
        $r = $this->submit('RPT');
        $status = fn () => $this->get("/permohonan/{$r->id}")->inertiaProps('request.display_status');
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'siapkan'));
        $this->assertSame('diproses', $status());
        $this->e->messageOpd($this->st($r, 'siapkan'), 'Selesai jam berapa?', true);
        $this->assertSame('menunggu_opd', $status());
        $this->assertSame('diproses', $r->fresh()->status, 'Status tersimpan tidak berubah');

        RequestStage::create(['service_request_id' => $r->id, 'phase_key' => 'f1', 'stage_key' => 'lain', 'type' => 'team', 'name' => 'Lain', 'team_id' => $this->st($r, 'siapkan')->team_id, 'status' => 'in_progress', 'after' => []]);
        $this->assertSame('diproses', $status(), 'Tim lain masih bekerja');
    }

    public function test_beranda_dan_kabar_setelah_selesai(): void
    {
        $r = $this->submit('RPT');
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'siapkan'));
        $giliran = function () use ($r) {
            $this->as('verifikasi@spbe.test');

            return collect($this->get('/beranda')->inertiaProps('upcoming'))->contains(fn ($s) => $s['request']['id'] === $r->id);
        };
        $this->assertFalse($giliran(), 'Hasil ditutup tim, bukan giliran Tim Verifikasi');

        $this->as('infra@spbe.test');
        $this->e->complete($this->st($r, 'siapkan'), null, 'berhasil', 'Tautan rapat');
        $opd = $this->as('opd.bkd@spbe.test');
        $selesai = fn () => array_column($this->get('/beranda')->inertiaProps('finished'), 'id');
        $this->assertContains($r->id, $selesai());
        $this->assertTrue($opd->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], 'Hasil akhir tersedia') && str_starts_with($n->data['body'], $r->title)));
        $r->fresh()->update(['completed_at' => now()->subDays(20)]);
        $this->assertNotContains($r->id, $selesai());

        $this->as('opd.dinkes@spbe.test');
        $r->fresh()->update(['completed_at' => now()]);
        $this->assertNotContains($r->id, $selesai(), 'OPD lain tidak melihatnya');
    }
}
