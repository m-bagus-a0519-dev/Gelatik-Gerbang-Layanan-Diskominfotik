<?php

namespace Tests\Feature;

use App\Models\Opd;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\Branding;
use App\Support\StageStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji PWA sesi P1 & P2 (docs/14 §10):
 * manifest (tanpa orientation, ada shortcuts, ikon dari logo), batas tertahan per langkah,
 * dan perkiraan giliran (minimal 5 sampel, waktu menunggu OPD tidak dihitung).
 */
class PwaP1P2Test extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::forget(StageStats::CACHE_KEY);
    }

    public function test_manifest_tanpa_orientation_ada_shortcuts_dan_ikon_dari_logo(): void
    {
        $res = $this->get('/manifest.webmanifest')->assertOk();
        $json = $res->json();

        $this->assertArrayNotHasKey('orientation', $json);
        $this->assertSame('/', $json['id']);
        $this->assertSame('/?sumber=pwa', $json['start_url']);
        $this->assertCount(2, $json['shortcuts']);
        $this->assertSame('/?sumber=pwa', $json['shortcuts'][0]['url']);
        $this->assertSame('/permohonan', $json['shortcuts'][1]['url']);

        // Saat logo diunggah, ikon 192/512/maskable-512 dibuat ulang dari logo dan dipakai manifest.
        $logo = UploadedFile::fake()->image('logo.png', 256, 256);
        Branding::saveLogo($logo);

        $after = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertStringStartsWith('/branding/icon/192', $after['icons'][0]['src']);
        $this->assertStringStartsWith('/branding/icon/512', $after['icons'][1]['src']);
        $this->assertStringStartsWith('/branding/icon/maskable-512', $after['icons'][2]['src']);

        $this->get('/branding/icon/192')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_batas_tertahan_per_langkah_dan_menunggu_opd_tidak_dihitung_terlambat(): void
    {
        $this->travelTo('2026-12-18 03:00:00'); // Jumat; batas dihitung hari kerja
        $service = Service::with('activeVersion')->firstOrFail();
        $ver = $service->activeVersion;
        $def = $ver->definition;
        // Atur batas tertahan khusus langkah pertama = 7 hari.
        $def['phases'][0]['stages'][0]['stall_days'] = 7;
        $ver->update(['definition' => $def]);

        $opd = Opd::firstOrFail();
        $opdUser = User::where('role', 'opd')->firstOrFail();
        $team = Team::where('code', 'IDS')->firstOrFail();

        $req = ServiceRequest::create([
            'ticket_no' => 'STL-1001', 'service_id' => $service->id, 'service_version_id' => $ver->id,
            'opd_id' => $opd->id, 'user_id' => $opdUser->id, 'title' => 'Uji Batas Tertahan',
            'status' => 'diproses', 'current_phase' => 'f1', 'submitted_at' => now()->subDays(5),
        ]);
        $req->timestamps = false;
        $req->forceFill(['updated_at' => now()->subDays(5)])->save();
        RequestPhase::create(['service_request_id' => $req->id, 'phase_key' => 'f1', 'name' => 'Fase 1', 'position' => 1, 'status' => 'active', 'opened_by' => 'submission']);

        $stageKey = $def['phases'][0]['stages'][0]['key'];
        $stage = RequestStage::create([
            'service_request_id' => $req->id, 'phase_key' => 'f1', 'stage_key' => $stageKey,
            'type' => 'team', 'team_id' => $team->id, 'name' => 'Telaah', 'status' => 'in_progress',
            'started_at' => now()->subDays(5),
        ]);
        $stage->timestamps = false;
        $stage->forceFill(['updated_at' => now()->subDays(5)])->save();

        // Umur 5 hari < batas khusus 7 hari → belum tertahan.
        $this->assertSame(7, StageStats::stallDaysFor($req->fresh(['version']), $stage));
        $this->assertFalse(StageStats::isStalled($req->fresh(['version', 'stages'])));

        // Umur 10 hari kalender = 8 hari kerja > batas 7 → tertahan.
        $stage->forceFill(['updated_at' => now()->subDays(10)])->save();
        $this->assertTrue(StageStats::isStalled($req->fresh(['version', 'stages'])));

        // Jika statusnya waiting_opd, tidak dihitung tertahan meski lewat batas.
        $stage->forceFill(['status' => 'waiting_opd'])->save();
        $this->assertFalse(StageStats::isStalled($req->fresh(['version', 'stages'])));
    }

    public function test_perkiraan_giliran_butuh_minimal_lima_sampel_dan_keluarkan_waktu_opd(): void
    {
        $this->travelTo('2026-12-22 17:00:00'); // tengah malam WIB; sampel di bawah Senin–Jumat penuh
        $service = Service::firstOrFail();
        $opd = Opd::firstOrFail();
        $opdUser = User::where('role', 'opd')->firstOrFail();
        $team = Team::where('code', 'IDS')->firstOrFail();

        $mkDone = function (int $idx, int $totalDays, int $opdWaitDays) use ($service, $opd, $opdUser, $team) {
            $req = ServiceRequest::create([
                'ticket_no' => "EST-{$idx}", 'service_id' => $service->id, 'service_version_id' => $service->active_version_id,
                'opd_id' => $opd->id, 'user_id' => $opdUser->id, 'title' => "Sampel {$idx}",
                'status' => 'selesai', 'current_phase' => 'f1', 'submitted_at' => now()->subDays(20),
            ]);
            RequestStage::create([
                'service_request_id' => $req->id, 'phase_key' => 'f1', 'stage_key' => 'step_ukur',
                'type' => 'team', 'team_id' => $team->id, 'name' => 'Langkah Ukur', 'status' => 'done',
                'started_at' => now()->subDays(10 + $totalDays)->subDays(1), 'completed_at' => now()->subDays(11),
                'opd_wait_seconds' => $opdWaitDays * 86400,
            ]);
        };

        // 4 sampel (< 5): belum boleh menampilkan perkiraan hari/tanggal.
        for ($i = 1; $i <= 4; $i++) {
            $mkDone($i, 5, 3); // waktu kerja efektif = 2 hari
        }
        Artisan::call('portal:statistik-langkah');
        $this->assertNull(StageStats::avgDays($service->id, 'step_ukur'));

        // Buat permohonan aktif dengan step_ukur (active) dan step_berikut (waiting).
        $activeReq = ServiceRequest::create([
            'ticket_no' => 'EST-LIVE', 'service_id' => $service->id, 'service_version_id' => $service->active_version_id,
            'opd_id' => $opd->id, 'user_id' => $opdUser->id, 'title' => 'Permohonan Aktif',
            'status' => 'diproses', 'current_phase' => 'f1', 'submitted_at' => now(),
        ]);
        RequestStage::create(['service_request_id' => $activeReq->id, 'phase_key' => 'f1', 'stage_key' => 'step_ukur', 'type' => 'team', 'team_id' => $team->id, 'name' => 'Langkah Ukur', 'status' => 'in_progress']);
        $waiting = RequestStage::create(['service_request_id' => $activeReq->id, 'phase_key' => 'f1', 'stage_key' => 'step_berikut', 'type' => 'team', 'team_id' => $team->id, 'name' => 'Langkah Berikut', 'status' => 'waiting']);

        $estLow = StageStats::estimateForWaiting($waiting);
        $this->assertNull($estLow['estimate_days']);
        $this->assertSame('1 langkah lagi', $estLow['label']);

        // Tambah sampel ke-5 (waktu kerja efektif 2 hari, karena 3 hari menunggu OPD dikeluarkan).
        $mkDone(5, 5, 3);
        StageStats::rebuild();
        $this->assertSame(2.0, StageStats::avgDays($service->id, 'step_ukur'));

        $estReady = StageStats::estimateForWaiting($waiting);
        $this->assertSame(2.0, $estReady['estimate_days']);
        $this->assertStringContainsString('perkiraan', $estReady['label']);
    }
}
