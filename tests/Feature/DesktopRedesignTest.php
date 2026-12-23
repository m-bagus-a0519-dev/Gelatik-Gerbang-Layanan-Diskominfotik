<?php

namespace Tests\Feature;

use App\Models\Opd;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Modules\Slots;
use App\Support\SupervisorDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji redesain desktop (docs/16 §10):
 * halaman depan publik "/", redirect pengguna masuk, dialog login dengan intended,
 * kolom opsional estimate_label, presenter SupervisorDashboard terbatas lingkup, dan slot modul AI.
 */
class DesktopRedesignTest extends TestCase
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
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_halaman_depan_tamu_menampilkan_katalog_aktif_dan_estimate_label_opsional(): void
    {
        // Buat layanan nonaktif dan layanan aktif tanpa estimate_label untuk memastikan filter & sifat opsionalnya.
        $inactive = Service::create([
            'code' => 'DRAF-ONLY', 'name' => 'Layanan Belum Terbit', 'category' => 'Uji',
            'icon' => 'box', 'is_active' => false, 'estimate_label' => '± 1 hari',
        ]);
        $activeNoEst = Service::where('is_active', true)->whereNotNull('active_version_id')->firstOrFail();
        $activeNoEst->update(['estimate_label' => null]);

        $res = $this->get('/')->assertOk();
        $page = $res->viewData('page');
        $this->assertSame('Public/Home', $page['component']);
        $this->assertFalse($page['props']['openLogin']);

        $codes = collect($page['props']['services'])->pluck('code')->all();
        $this->assertContains($activeNoEst->code, $codes);
        $this->assertNotContains($inactive->code, $codes);

        // estimate_label opsional: layanan dengan nilai null tetap tampil tanpa galat.
        $row = collect($page['props']['services'])->firstWhere('code', $activeNoEst->code);
        $this->assertNull($row['estimate_label']);

        // Rute /login menampilkan halaman depan yang sama dengan dialog terbuka.
        $loginRes = $this->get('/login')->assertOk();
        $this->assertSame('Public/Home', $loginRes->viewData('page')['component']);
        $this->assertTrue($loginRes->viewData('page')['props']['openLogin']);
    }

    public function test_pengguna_yang_sudah_masuk_diarahkan_dari_root_ke_beranda(): void
    {
        $this->actingAs($this->user('opd.bkd@spbe.test'))->get('/')->assertRedirect('/beranda');
        $this->actingAs($this->user('kabid.tik@spbe.test'))->get('/')->assertRedirect('/beranda');
    }

    public function test_login_lewat_dialog_dengan_intended_ke_formulir_layanan(): void
    {
        // Operator OPD masuk lewat tombol Ajukan → diarahkan langsung ke formulir layanan.
        $this->post('/login', [
            'email' => 'opd.bkd@spbe.test',
            'password' => 'password',
            'intended' => '/layanan/APP/ajukan',
        ])->assertRedirect('/layanan/APP/ajukan');

        $this->post('/logout');

        // Peran internal yang kebetulan mengirim intended /layanan/... tetap diarahkan ke /beranda (tidak 403).
        $this->post('/login', [
            'email' => 'kabid.tik@spbe.test',
            'password' => 'password',
            'intended' => '/layanan/APP/ajukan',
        ])->assertRedirect('/beranda');

        $this->post('/logout');

        // URL luar ditolak sebagai intended (aman dari open redirect).
        $this->post('/login', [
            'email' => 'opd.bkd@spbe.test',
            'password' => 'password',
            'intended' => 'https://contoh-luar.test/phish',
        ])->assertRedirect('/beranda');
    }

    public function test_presenter_beranda_pengawas_hanya_menghitung_dalam_lingkup(): void
    {
        $kabidTik = $this->user('kabid.tik@spbe.test');
        $kabidSpbe = $this->user('kabid.spbe@spbe.test');
        $sandi = Team::where('code', 'SANDI')->firstOrFail();
        $infraDep = Team::where('code', 'INFRA-DEP')->firstOrFail();

        $beforeTik = SupervisorDashboard::for($kabidTik);
        $beforeSpbe = SupervisorDashboard::for($kabidSpbe);

        $service = Service::firstOrFail();
        $opd = Opd::firstOrFail();
        $opdUser = User::where('role', 'opd')->firstOrFail();

        // Tambahkan 1 permohonan tertahan di tim SANDI (di luar bidang TIK).
        $reqSandi = ServiceRequest::create([
            'ticket_no' => 'SND-9901', 'service_id' => $service->id, 'service_version_id' => $service->active_version_id,
            'opd_id' => $opd->id, 'user_id' => $opdUser->id, 'title' => 'Audit Sandi Rahasia',
            'status' => 'diproses', 'current_phase' => 'f1', 'submitted_at' => now()->subDays(10),
        ]);
        $reqSandi->timestamps = false;
        $reqSandi->forceFill(['updated_at' => now()->subDays(10)])->save();
        RequestPhase::create(['service_request_id' => $reqSandi->id, 'phase_key' => 'f1', 'name' => 'Fase 1', 'position' => 1, 'status' => 'active', 'opened_by' => 'submission']);
        $stageSandi = RequestStage::create(['service_request_id' => $reqSandi->id, 'phase_key' => 'f1', 'stage_key' => 'sandi_1', 'type' => 'team', 'team_id' => $sandi->id, 'name' => 'Audit Sandi', 'status' => 'in_progress', 'started_at' => now()->subDays(10)]);
        $stageSandi->timestamps = false;
        $stageSandi->forceFill(['updated_at' => now()->subDays(10)])->save();

        $afterSandiTik = SupervisorDashboard::for($kabidTik);
        $afterSandiSpbe = SupervisorDashboard::for($kabidSpbe);

        // Angka Kabid TIK tidak berubah sama sekali karena SANDI di luar bidang TIK.
        $this->assertSame($beforeTik['kpis']['running'], $afterSandiTik['kpis']['running']);
        $this->assertSame($beforeTik['kpis']['stalled'], $afterSandiTik['kpis']['stalled']);
        $this->assertNotContains($reqSandi->id, array_column($afterSandiTik['attention'], 'id'));

        // Angka Kabid SPBE (semua tim) naik +1 pada running dan stalled.
        $this->assertSame($beforeSpbe['kpis']['running'] + 1, $afterSandiSpbe['kpis']['running']);
        $this->assertSame($beforeSpbe['kpis']['stalled'] + 1, $afterSandiSpbe['kpis']['stalled']);
        $this->assertContains($reqSandi->id, array_column($afterSandiSpbe['attention'], 'id'));

        // Tambahkan 1 permohonan tertahan di INFRA-DEP (bidang TIK) → Kabid TIK langsung meningkat +1.
        $reqTik = ServiceRequest::create([
            'ticket_no' => 'TIK-9902', 'service_id' => $service->id, 'service_version_id' => $service->active_version_id,
            'opd_id' => $opd->id, 'user_id' => $opdUser->id, 'title' => 'Server TIK Tertahan',
            'status' => 'diproses', 'current_phase' => 'f1', 'submitted_at' => now()->subDays(10),
        ]);
        $reqTik->timestamps = false;
        $reqTik->forceFill(['updated_at' => now()->subDays(10)])->save();
        RequestPhase::create(['service_request_id' => $reqTik->id, 'phase_key' => 'f1', 'name' => 'Fase 1', 'position' => 1, 'status' => 'active', 'opened_by' => 'submission']);
        $stageTik = RequestStage::create(['service_request_id' => $reqTik->id, 'phase_key' => 'f1', 'stage_key' => 'infra_1', 'type' => 'team', 'team_id' => $infraDep->id, 'name' => 'Deploy', 'status' => 'in_progress', 'started_at' => now()->subDays(10)]);
        $stageTik->timestamps = false;
        $stageTik->forceFill(['updated_at' => now()->subDays(10)])->save();

        $afterTik = SupervisorDashboard::for($kabidTik);
        $this->assertSame($beforeTik['kpis']['running'] + 1, $afterTik['kpis']['running']);
        $this->assertSame($beforeTik['kpis']['stalled'] + 1, $afterTik['kpis']['stalled']);
        $this->assertContains($reqTik->id, array_column($afterTik['attention'], 'id'));
    }

    public function test_slot_asisten_ai_dan_beranda_anggota_koordinator(): void
    {
        // Slot asisten AI kosong saat sakelar modul_ai nonaktif.
        $this->assertSame([], Slots::resolve('floating.assistant', ['user' => null, 'path' => '/']));

        // Saat sakelar modul_ai aktif, slot asisten AI tersedia di publik maupun internal.
        $this->switchOn('modul_ai');
        $slots = Slots::resolve('floating.assistant', ['user' => null, 'path' => '/']);
        $this->assertCount(1, $slots);
        $this->assertSame('modul::ai/AssistantWidget', $slots[0]['component']);

        // Beranda anggota dan koordinator mengembalikan struktur presenter masing-masing.
        $memberRes = $this->actingAs($this->user('uji.beban@spbe.test'))->get('/beranda')->assertOk();
        $this->assertNotNull($memberRes->viewData('page')['props']['member']);

        $coordRes = $this->actingAs($this->user('koordinator.infra@spbe.test'))->get('/beranda')->assertOk();
        $this->assertNotEmpty($coordRes->viewData('page')['props']['coordinatorBoards']);
    }

    public function test_layanan_unggulan_urutan_admin_opsional_fallback_populer_dan_terakhir_diajukan_opd(): void
    {
        $admin = $this->user('adminweb@spbe.test');
        $active = Service::where('is_active', true)->whereNotNull('active_version_id')->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $active->count());

        // Kosong (belum ada featured) + fallback default 'popular' → tetap mengembalikan maksimal 6 layanan terpopuler.
        $fallbackList = \App\Support\FeaturedServices::list(6);
        $this->assertNotEmpty($fallbackList);
        $this->assertLessThanOrEqual(6, $fallbackList->count());

        // Admin mengatur urutan khusus, menandai layanan cepat, dan mematikan tampilan di desktop (opsional).
        $first = $active[1];
        $second = $active[0];
        $payload = $active->values()->map(fn (Service $s, int $i) => [
            'id' => $s->id,
            'featured' => in_array($s->id, [$first->id, $second->id], true),
            'featured_order' => $s->id === $first->id ? 1 : ($s->id === $second->id ? 2 : $i + 10),
            'estimate_label' => $s->id === $first->id ? '± 1 hari kerja' : $s->estimate_label,
            'is_fast' => $s->id === $first->id,
        ])->all();

        $this->actingAs($admin)->put('/penyusun/unggulan', [
            'show_desktop' => false,
            'show_mobile' => true,
            'fallback' => 'popular',
            'services' => $payload,
        ])->assertRedirect();

        $ordered = \App\Support\FeaturedServices::list(6);
        $this->assertSame([$first->code, $second->code], $ordered->pluck('code')->all());
        $this->assertTrue($ordered[0]->is_fast);
        $this->assertSame('± 1 hari kerja', $ordered[0]->estimate_label);

        // Opsi tampil desktop = false & HP = true tercermin di halaman depan publik (sebagai tamu).
        $this->post('/logout');
        $pub = $this->get('/')->assertOk()->viewData('page')['props'];
        $this->assertFalse($pub['featuredSettings']['show_desktop']);
        $this->assertTrue($pub['featuredSettings']['show_mobile']);

        // "Terakhir Anda ajukan" hanya menampilkan layanan OPD tersebut (tidak bocor antar OPD).
        $bkd = $this->user('opd.bkd@spbe.test');
        $bappeda = $this->user('opd.bappeda@spbe.test');
        ServiceRequest::where('opd_id', $bappeda->opd_id)->delete();
        ServiceRequest::create([
            'ticket_no' => 'BKD-LAST', 'service_id' => $first->id, 'service_version_id' => $first->active_version_id,
            'opd_id' => $bkd->opd_id, 'user_id' => $bkd->id, 'title' => 'Pengajuan Terakhir BKD',
            'status' => 'diproses', 'current_phase' => 'f1', 'submitted_at' => now()->addMinute(),
        ]);

        $bkdHome = $this->actingAs($bkd)->get('/beranda')->assertOk()->viewData('page')['props'];
        $this->assertSame($first->code, $bkdHome['lastRequested']['code']);

        $bappedaHome = $this->actingAs($bappeda)->get('/beranda')->assertOk()->viewData('page')['props'];
        $this->assertNull($bappedaHome['lastRequested']);
    }
}
