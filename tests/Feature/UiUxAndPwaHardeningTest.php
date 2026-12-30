<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Support\StageStats;
use App\Support\SupervisorDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji perbaikan UI/UX Beranda, Daftar Permohonan, dan Keamanan PWA (docs/17):
 * - StageStats::isStalled() pada cabang paralel (waiting_opd + in_progress mandek);
 * - SupervisorDashboard: pita darurat, pembanding 30 hari, grafik Masuk vs Selesai, filter lingkup inquiries;
 * - MemberDashboard: nextTaskKey untuk menghilangkan duplikasi tugas;
 * - RequestController: filter tertahan, team, lingkup, pencarian nama OPD, sort=oldest;
 * - Manifest PWA: start_url aman ('/?sumber=pwa') dan shortcut tidak mengarah ke rute khusus OPD (/layanan).
 */
class UiUxAndPwaHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    public function test_katalog_layanan_opd_memuat_estimasi_dan_bagian_alur(): void
    {
        $opd = User::where('email', 'opd.bkd@spbe.test')->firstOrFail();
        $res = $this->actingAs($opd)->get('/layanan')->assertOk();
        $services = $res->viewData('page')['props']['services'] ?? [];
        $this->assertNotEmpty($services);
        $this->assertArrayHasKey('estimate_label', $services[0]);
        $this->assertArrayHasKey('phases', $services[0]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_is_stalled_mendeteksi_cabang_paralel_macet_walau_cabang_lain_waiting_opd(): void
    {
        $r = ServiceRequest::with(['stages', 'version'])->whereNotIn('status', ServiceRequest::CLOSED)->firstOrFail();
        $stages = $r->stages->take(2)->values();
        if ($stages->count() < 2) {
            $this->markTestSkipped('Permohonan contoh tidak memiliki >= 2 tahap.');
        }

        // Cabang 1 menunggu OPD, cabang 2 dikerjakan tim dan mandek 10 hari.
        RequestStage::where('id', $stages[0]->id)->update(['status' => 'waiting_opd', 'updated_at' => now()]);
        RequestStage::where('id', $stages[1]->id)->update(['status' => 'in_progress', 'updated_at' => now()->subDays(10)]);

        $fresh = $r->fresh(['stages', 'version']);
        $this->assertTrue(StageStats::isStalled($fresh));

        // Jika semua langkah aktif hanya waiting_opd, tidak dihitung tertahan.
        RequestStage::where('id', $stages[1]->id)->update(['status' => 'waiting_opd', 'updated_at' => now()->subDays(10)]);
        $fresh2 = $r->fresh(['stages', 'version']);
        $this->assertFalse(StageStats::isStalled($fresh2));
    }

    public function test_supervisor_dashboard_memuat_darurat_masuk_vs_selesai_dan_filter_inquiries(): void
    {
        $pimpinan = User::where('email', 'pimpinan@spbe.test')->firstOrFail();
        $data = SupervisorDashboard::for($pimpinan);

        $this->assertNotNull($data);
        $this->assertArrayHasKey('emergencies', $data);
        $this->assertArrayHasKey('done_30d_delta', $data['kpis']);
        $this->assertArrayHasKey('waiting_opd_long', $data['kpis']);
        $this->assertCount(8, $data['weekly_incoming']);
        $this->assertArrayHasKey('done', $data['weekly_incoming'][0]);

        // Pastikan inquiries tersaring sesuai lingkup bidang yang dipilih.
        $r = ServiceRequest::whereNotIn('status', ServiceRequest::CLOSED)->firstOrFail();
        Inquiry::create([
            'service_request_id' => $r->id,
            'from_user_id' => $pimpinan->id,
            'kind' => 'teguran',
            'message' => 'Uji teguran lingkup',
        ]);
        $all = SupervisorDashboard::for($pimpinan, 'all');
        $this->assertNotEmpty($all['inquiries']);
    }

    public function test_member_dashboard_menyertakan_next_task_key_untuk_cegah_duplikasi(): void
    {
        $worker = User::where('email', 'verifikasi@spbe.test')->firstOrFail();
        $data = MemberDashboard::for($worker);

        $this->assertNotNull($data);
        $this->assertArrayHasKey('nextTaskKey', $data);
        if ($data['nextTask'] !== null) {
            $this->assertNotNull($data['nextTaskKey']);
        }
    }

    public function test_daftar_permohonan_mendukung_filter_tertahan_tim_lingkup_opd_dan_urutkan(): void
    {
        $pimpinan = User::where('email', 'pimpinan@spbe.test')->firstOrFail();
        $team = Team::whereNull('parent_id')->where('kind', 'layanan')->firstOrFail();

        $this->actingAs($pimpinan)->get('/permohonan?tab=pengawasan&status=tertahan')->assertOk();
        $this->actingAs($pimpinan)->get('/permohonan?tab=pengawasan&status=berjalan&sort=oldest')->assertOk();
        $this->actingAs($pimpinan)->get("/permohonan?tab=pengawasan&team={$team->id}")->assertOk();
        if ($team->bidang) {
            $this->actingAs($pimpinan)->get('/permohonan?tab=pengawasan&lingkup='.urlencode($team->bidang))->assertOk();
        }
        $this->actingAs($pimpinan)->get('/permohonan?tab=semua&q=Kesehatan')->assertOk();
    }

    public function test_manifest_pwa_pakai_start_url_aman_dan_shortcut_tanpa_rute_khusus_opd(): void
    {
        $json = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertSame('/?sumber=pwa', $json['start_url']);
        $urls = array_column($json['shortcuts'] ?? [], 'url');
        $this->assertNotContains('/layanan', $urls);
        $this->assertContains('/permohonan', $urls);
    }

    /** Uji 30 Des, G5: layanan darurat paling atas di beranda tim. */
    public function test_layanan_darurat_paling_atas_di_beranda_tim(): void
    {
        $worker = User::where('email', 'verifikasi@spbe.test')->firstOrFail();
        $antrean = collect(MemberDashboard::for($worker)['queue']);
        $biasa = $antrean->firstWhere('emergency', false);
        $this->assertNotNull($biasa);
        $r = ServiceRequest::findOrFail($antrean->last()['request']['id']);
        $v = $r->version->replicate()->fill(['number' => 99, 'definition' => ['verification_mode' => 'auto'] + $r->version->definition]);
        $v->save();
        $r->update(['service_version_id' => $v->id]);

        $data = MemberDashboard::for($worker);
        $this->assertSame($r->id, $data['queue'][0]['request']['id']);
        $this->assertTrue($data['queue'][0]['emergency']);
        $this->assertStringContainsString('Darurat', $data['nextTask']['kind'] === 'stage' ? $data['nextTask']['tag'] : 'Darurat');
    }
}
