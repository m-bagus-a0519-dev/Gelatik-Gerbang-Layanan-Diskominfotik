<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Opd;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\StagePart;
use App\Models\SupervisionScope;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji lingkup pengawasan dan peran ganda (docs/13-lingkup-pengawasan.md):
 * bidang tim + pewarisan sub-tim, supervision_scopes, hak melihat/menegur/koordinasi/mengerjakan, dan jejak audit.
 */
class SupervisionScopeTest extends TestCase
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

    /** Buat permohonan minimal dengan satu tahap tim agar skenario visibilitas dan teguran terisolasi. */
    private function makeRequestForTeam(Team $team, string $title, string $status = 'ready', bool $withPart = false): array
    {
        $service = Service::firstOrFail();
        $opd = Opd::firstOrFail();
        $opdUser = User::where('role', 'opd')->firstOrFail();

        $req = ServiceRequest::create([
            'ticket_no' => 'TST-'.rand(1000, 9999),
            'service_id' => $service->id,
            'service_version_id' => $service->active_version_id,
            'opd_id' => $opd->id,
            'user_id' => $opdUser->id,
            'title' => $title,
            'status' => 'diproses',
            'current_phase' => 'f1',
            'submitted_at' => now(),
        ]);

        RequestPhase::create([
            'service_request_id' => $req->id,
            'phase_key' => 'f1',
            'name' => 'Fase 1',
            'position' => 1,
            'status' => 'active',
            'opened_by' => 'submission',
        ]);

        $stage = RequestStage::create([
            'service_request_id' => $req->id,
            'phase_key' => 'f1',
            'stage_key' => 'langkah_'.strtolower($team->code).'_'.rand(10, 99),
            'type' => 'team',
            'team_id' => $team->id,
            'name' => 'Langkah '.$team->name,
            'status' => $status,
            'started_at' => $status === 'in_progress' ? now() : null,
        ]);

        $part = null;
        if ($withPart) {
            $part = StagePart::create([
                'request_stage_id' => $stage->id,
                'part_key' => 'bagian_1',
                'name' => 'Bagian 1',
                'team_id' => $team->id,
                'status' => 'pending',
            ]);
        }

        return [$req, $stage, $part];
    }

    public function test_pimpinan_tanpa_lingkup_tetap_melihat_semua_permohonan(): void
    {
        $pimpinan = $this->user('pimpinan@spbe.test');
        $this->assertSame(0, SupervisionScope::where('user_id', $pimpinan->id)->count());
        $this->assertTrue($pimpinan->isSupervisor());
        $this->assertTrue($pimpinan->hasAllTeamSupervision());

        $totalNonDraft = ServiceRequest::where('status', '!=', 'draft')->count();
        $this->assertSame($totalNonDraft, ServiceRequest::visibleTo($pimpinan)->count());

        $sandi = Team::where('code', 'SANDI')->firstOrFail();
        [$req] = $this->makeRequestForTeam($sandi, 'Permohonan Persandian');
        $this->actingAs($pimpinan)->get("/permohonan/{$req->id}")->assertOk();
        $this->actingAs($pimpinan)->post("/permohonan/{$req->id}/pertanyaan", [
            'kind' => 'pertanyaan',
            'team_id' => $sandi->id,
            'message' => 'Mohon laporan progres.',
        ])->assertRedirect();
    }

    public function test_kabid_tik_lingkup_bidang_melihat_menegur_dan_tidak_bisa_mengerjakan_tim_awasi(): void
    {
        $kabidTik = $this->user('kabid.tik@spbe.test');
        $infraDep = Team::where('code', 'INFRA-DEP')->firstOrFail();
        $sandi = Team::where('code', 'SANDI')->firstOrFail();
        $kiufBeban = Team::where('code', 'KIUF-BEBAN')->firstOrFail();

        [$reqTik, $stageTik] = $this->makeRequestForTeam($infraDep, 'Deploy Server TIK', 'in_progress');
        [$reqSandi] = $this->makeRequestForTeam($sandi, 'Insiden Siber Persandian', 'ready');

        // Melihat permohonan tim TIK mana pun (termasuk INFRA-DEP yang bukan tim koordinasinya).
        $this->actingAs($kabidTik)->get("/permohonan/{$reqTik->id}")->assertOk();

        // Tidak melihat permohonan yang hanya menyentuh tim di luar bidang TIK.
        $this->actingAs($kabidTik)->get("/permohonan/{$reqSandi->id}")->assertForbidden();

        // Bisa menegur tim TIK.
        $this->actingAs($kabidTik)->post("/permohonan/{$reqTik->id}/pertanyaan", [
            'kind' => 'teguran',
            'team_id' => $infraDep->id,
            'message' => 'Mohon percepat deployment.',
        ])->assertRedirect();

        // Ditolak menegur tim di luar lingkup (meski dikirim ke permohonan yang boleh ia lihat).
        $this->actingAs($kabidTik)->post("/permohonan/{$reqTik->id}/pertanyaan", [
            'kind' => 'teguran',
            'team_id' => $sandi->id,
            'message' => 'Teguran di luar lingkup.',
        ])->assertForbidden();

        // Pengawasan tidak memberi hak mengerjakan langkah tim yang hanya diawasi.
        $this->actingAs($kabidTik)->post("/tahap/{$stageTik->id}/complete", [
            'handover_note' => 'Mencoba menyelesaikan tanpa keanggotaan.',
        ])->assertForbidden();

        // Tetap bisa mengerjakan langkah tim tempat ia menjadi anggota.
        TeamMembership::create(['user_id' => $kabidTik->id, 'team_id' => $kiufBeban->id, 'role' => 'anggota']);
        $kabidTik->forgetMemberships();
        [$reqOwn, $stageOwn] = $this->makeRequestForTeam($kiufBeban, 'Uji Beban Milik Sendiri', 'ready');

        $this->actingAs($kabidTik)->post("/tahap/{$stageOwn->id}/accept")->assertRedirect();
        $this->assertSame('in_progress', $stageOwn->fresh()->status);
    }

    public function test_sub_tim_baru_di_bidang_tik_otomatis_masuk_lingkup(): void
    {
        $kabidTik = $this->user('kabid.tik@spbe.test');
        $infra = Team::where('code', 'INFRA')->firstOrFail();

        // Buat sub-tim baru di bawah INFRA (bidang TIK) lewat halaman Tim oleh admin web.
        $this->actingAs($this->user('adminweb@spbe.test'))->post('/tim', [
            'code' => 'INFRA-CLOUD',
            'name' => 'Sub Tim Cloud TIK',
            'color' => 'teal',
            'parent_id' => $infra->id,
            'bidang' => 'Lainnya', // harus diabaikan dan mewarisi induk
        ])->assertRedirect();

        $sub = Team::where('code', 'INFRA-CLOUD')->firstOrFail();
        $this->assertNull($sub->bidang);
        $this->assertSame('TIK', $sub->effectiveBidang());
        $this->assertContains($sub->id, $kabidTik->supervisedTeamIds());

        [$reqNew] = $this->makeRequestForTeam($sub, 'Migrasi Cloud Baru');
        $this->actingAs($kabidTik)->get("/permohonan/{$reqNew->id}")->assertOk();
        $this->actingAs($kabidTik)->post("/permohonan/{$reqNew->id}/pertanyaan", [
            'kind' => 'pertanyaan',
            'team_id' => $sub->id,
            'message' => 'Bagaimana progres migrasi cloud?',
        ])->assertRedirect();
    }

    public function test_kabid_spbe_koordinator_dan_lingkup_semua_tim_hak_koordinator_hanya_di_timnya(): void
    {
        $kabidSpbe = $this->user('kabid.spbe@spbe.test');
        $pse = Team::where('code', 'PSE')->firstOrFail();
        $kiuf = Team::where('code', 'KIUF')->firstOrFail();
        $pseMember = $this->user('pse@spbe.test');

        [, $stagePse, $partPse] = $this->makeRequestForTeam($pse, 'Pendaftaran PSE', 'in_progress', true);
        [, $stageKiuf, $partKiuf] = $this->makeRequestForTeam($kiuf, 'Pengujian KIUF', 'in_progress', true);

        // Di tim yang ia koordinasikan (PSE): bisa menunjuk orang dan melewati bagian.
        $this->actingAs($kabidSpbe)->post("/tahap/{$stagePse->id}/tunjuk", [
            'user_ids' => [$pseMember->id],
        ])->assertRedirect();

        $this->actingAs($kabidSpbe)->post("/tahap/{$stagePse->id}/bagian/{$partPse->part_key}/lewati", [
            'reason' => 'Tidak diperlukan untuk layanan ini.',
        ])->assertRedirect();
        $this->assertSame('skipped', $partPse->fresh()->status);

        // Di tim lain yang hanya diawasi (KIUF): ditolak menunjuk maupun melewati bagian.
        $this->actingAs($kabidSpbe)->post("/tahap/{$stageKiuf->id}/tunjuk", [
            'user_ids' => [$pseMember->id],
        ])->assertForbidden();

        $this->actingAs($kabidSpbe)->post("/tahap/{$stageKiuf->id}/bagian/{$partKiuf->part_key}/lewati", [
            'reason' => 'Mencoba melewati bagian tim lain.',
        ])->assertForbidden();
    }

    public function test_kabid_spbe_lingkup_semua_tim_melihat_tim_baru_tetapi_tidak_bisa_kelola_portal_atau_kerjakan(): void
    {
        $kabidSpbe = $this->user('kabid.spbe@spbe.test');

        // Buat tim induk baru di bidang baru.
        $timBaru = Team::create([
            'code' => 'AI-LAB',
            'name' => 'Tim Laboratorium AI',
            'kind' => 'layanan',
            'bidang' => 'Riset',
            'color' => 'indigo',
        ]);

        [$reqBaru, $stageBaru] = $this->makeRequestForTeam($timBaru, 'Eksperimen AI OPD', 'ready');

        // Melihat dan bisa menegur tim baru.
        $this->actingAs($kabidSpbe)->get("/permohonan/{$reqBaru->id}")->assertOk();
        $this->actingAs($kabidSpbe)->post("/permohonan/{$reqBaru->id}/pertanyaan", [
            'kind' => 'pertanyaan',
            'team_id' => $timBaru->id,
            'message' => 'Kapan tahap riset dimulai?',
        ])->assertRedirect();

        // Tidak bisa mengelola layanan, akun, atau mengerjakan langkah tim lain.
        $this->actingAs($kabidSpbe)->get('/penyusun')->assertForbidden();
        $this->actingAs($kabidSpbe)->get('/admin/pengguna')->assertForbidden();
        $this->actingAs($kabidSpbe)->post("/tahap/{$stageBaru->id}/accept")->assertForbidden();
    }

    public function test_perubahan_lingkup_pengawasan_tercatat_di_jejak_audit(): void
    {
        $admin = $this->user('superadmin@spbe.test'); // docs/19: lingkup pengawasan butuh pengawasan.kelola
        $pegawai = $this->user('ids@spbe.test');
        $sandi = Team::where('code', 'SANDI')->firstOrFail();

        $this->actingAs($admin)->put("/admin/pengguna/{$pegawai->id}", [
            'name' => $pegawai->name,
            'email' => $pegawai->email,
            'role' => 'pegawai',
            'title' => $pegawai->title,
            'is_active' => true,
            'memberships' => [['team_id' => Team::where('code', 'IDS')->value('id'), 'role' => 'anggota']],
            'supervision_mode' => 'custom',
            'supervision_bidangs' => ['TIK'],
            'supervision_team_ids' => [$sandi->id],
        ])->assertRedirect();

        $pegawai->refresh();
        $this->assertTrue($pegawai->isSupervisor());
        $this->assertContains($sandi->id, $pegawai->supervisedTeamIds());

        $log = Activity::where('action', 'user_updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('lingkup pengawasan:', $log->description);
        $this->assertStringContainsString('Bidang TIK', $log->description);
        $this->assertStringContainsString($sandi->name, $log->description);
    }

    public function test_halaman_beranda_tim_paket_dan_permohonan_pengawas_berfungsi(): void
    {
        $kabidTik = $this->user('kabid.tik@spbe.test');
        $kabidSpbe = $this->user('kabid.spbe@spbe.test');
        $pimpinan = $this->user('pimpinan@spbe.test');

        foreach ([$kabidTik, $kabidSpbe, $pimpinan] as $u) {
            $res = $this->actingAs($u)->get('/beranda')->assertOk();
            $page = $res->viewData('page');
            $this->assertNotNull($page['props']['supervision']);

            $this->actingAs($u)->get('/permohonan')->assertOk();
            $this->actingAs($u)->get('/permohonan?tab=pengawasan')->assertOk();
            $this->actingAs($u)->get('/tim')->assertOk();
            $this->actingAs($u)->get('/paket')->assertOk();
        }

        // Detail permohonan yang dibuka pengawas menampilkan tanda viewing_as_supervisor = true.
        $infraDep = Team::where('code', 'INFRA-DEP')->firstOrFail();
        [$reqTik] = $this->makeRequestForTeam($infraDep, 'Permohonan Diawasi TIK');
        $show = $this->actingAs($kabidTik)->get("/permohonan/{$reqTik->id}")->assertOk();
        $this->assertTrue($show->viewData('page')['props']['request']['viewing_as_supervisor']);
    }
}
