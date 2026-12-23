<?php

namespace Tests\Feature\Workflow;

use App\Models\Activity;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Support\Access;
use App\Workflow\DefinitionValidator;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Tahap A: akun per orang dengan keanggotaan banyak tim, koordinator memantau, wewenang paket setara di unit kerja,
 * penanggung jawab tahap, dasar SK, peringatan tim tanpa anggota, label superadmin.
 */
class MembershipTest extends WorkflowTestCase
{
    private function u(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function team(string $code): Team
    {
        return Team::where('code', $code)->firstOrFail();
    }

    /** Layanan uji: tahap paralel Uji beban (KIUF-BEBAN) dan Deployment (INFRA-DEP), lalu permohonan sampai tahap siap. */
    private function request(): ServiceRequest
    {
        $svc = Service::create(['code' => 'TMA', 'name' => 'Uji Tahap A', 'is_active' => true]);
        $v = ServiceVersion::create(['service_id' => $svc->id, 'number' => 1, 'status' => 'published', 'published_at' => now(), 'definition' => [
            'verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Fase', 'opened_by' => 'submission', 'ver_cards' => [], 'result_label' => 'Hasil',
                'stages' => [
                    ['key' => 'beban', 'team' => 'KIUF-BEBAN', 'package' => 'uji-beban', 'name' => 'Uji beban'],
                    ['key' => 'keamanan', 'team' => 'KIUF-KEAMANAN', 'package' => 'uji-keamanan', 'name' => 'Uji keamanan'],
                    ['key' => 'deploy', 'team' => 'INFRA-DEP', 'package' => 'infra-deploy', 'name' => 'Deployment'],
                ],
            ]],
        ]]);
        $svc->update(['active_version_id' => $v->id]);
        $r = $this->submit('TMA');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));

        return $r->fresh();
    }

    public function test_satu_orang_anggota_satu_tim_dan_koordinator_tim_lain(): void
    {
        $r = $this->request();
        $hendro = $this->u('koordinator.infra@spbe.test');

        $this->assertSame([$this->team('KIUF-BEBAN')->id], $hendro->workTeamIds());
        $this->assertContains($this->team('INFRA-DEP')->id, $hendro->coordinatedTeamIds());
        $this->assertTrue(Access::canActOnStage($hendro, $this->st($r, 'beban')));
        // Koordinator memantau, tidak mengerjakan tahap sub-tim yang ia koordinasikan.
        $this->assertFalse(Access::canActOnStage($hendro, $this->st($r, 'deploy')));
        $this->assertTrue(Access::canView($hendro, $r));

        $this->actingAs($hendro)->get('/beranda')->assertInertia(fn (Assert $p) => $p->component('Dashboard/Internal')
            ->where('queue', fn ($q) => collect($q)->pluck('name')->contains('Uji beban') && ! collect($q)->pluck('name')->contains('Deployment'))
            ->where('coordination.0.name', $this->team('INFRA')->name)
            ->where('coordination.0.requests', fn ($rows) => collect($rows)->contains('id', $r->id))
            ->where('auth.user.can.coordinate', true)
            ->where('auth.user.teams', fn ($t) => count($t) === 2));
    }

    public function test_mulai_kerjakan_mencatat_penanggung_jawab_dan_bisa_dialihkan(): void
    {
        $r = $this->request();
        $this->as('uji.keamanan@spbe.test');
        $this->post("/tahap/{$this->st($r, 'keamanan')->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame($this->u('uji.keamanan@spbe.test')->id, $this->st($r, 'keamanan')->assignee_id);

        $rahmat = $this->u('uji.keamanan2@spbe.test');
        $this->post("/tahap/{$this->st($r, 'keamanan')->id}/reassign", ['user_id' => $rahmat->id])->assertSessionHasNoErrors();
        $this->assertSame($rahmat->id, $this->st($r, 'keamanan')->assignee_id);
        $this->assertTrue($rahmat->notifications()->where('data', 'like', '%dialihkan kepada Anda%')->exists());

        // Bukan anggota unit itu: ditolak.
        $this->post("/tahap/{$this->st($r, 'keamanan')->id}/reassign", ['user_id' => $this->u('uji.beban@spbe.test')->id])->assertSessionHasErrors('user_id');
        // Anggota tim lain tidak bisa mengalihkan.
        $this->as('uji.beban@spbe.test');
        $this->post("/tahap/{$this->st($r, 'keamanan')->id}/reassign", ['user_id' => $rahmat->id])->assertForbidden();
    }

    public function test_koordinator_menunjuk_pengelola_paket(): void
    {
        $pkg = Package::where('code', 'uji-keamanan')->firstOrFail();
        $team = $this->team('KIUF-KEAMANAN');
        $yusuf = $this->u('uji.keamanan@spbe.test');
        $rahmat = $this->u('uji.keamanan2@spbe.test');
        $this->assertTrue(Access::canManagePackage($yusuf, $pkg));
        $this->assertTrue(Access::canManagePackage($rahmat, $pkg));

        $this->as('uji.keamanan@spbe.test');
        $this->put("/tim/{$team->id}/pengelola-paket", ['user_ids' => [$yusuf->id]])->assertForbidden();
        $this->as('koordinator.kiuf@spbe.test');
        $this->put("/tim/{$team->id}/pengelola-paket", ['user_ids' => [$rahmat->id]])->assertSessionHasNoErrors();

        $this->assertFalse(Access::canManagePackage($yusuf->fresh(), $pkg));
        $this->assertTrue(Access::canManagePackage($rahmat->fresh(), $pkg));
        $this->as('uji.keamanan@spbe.test');
        $this->put("/paket/{$pkg->id}", ['name' => $pkg->name])->assertForbidden();
        $this->get("/paket/{$pkg->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('canEdit', false));

        $this->as('koordinator.kiuf@spbe.test');
        $this->put("/tim/{$team->id}/pengelola-paket", ['user_ids' => []]);
        $this->assertTrue(Access::canManagePackage($yusuf->fresh(), $pkg));
    }

    public function test_admin_website_hanya_melihat_paket(): void
    {
        $pkg = Package::where('code', 'uji-keamanan')->firstOrFail();
        // docs/09 poin 6: admin website boleh mengubah tugas tim atas nama tim.
        $this->as('adminweb@spbe.test');
        $this->get("/paket/{$pkg->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('canEdit', true));
        $this->put("/paket/{$pkg->id}", ['name' => $pkg->name])->assertRedirect();
    }

    public function test_superadmin_bertindak_tercatat_untuk_tim(): void
    {
        $r = $this->request();
        $this->as('superadmin@spbe.test');
        $this->post("/tahap/{$this->st($r, 'deploy')->id}/accept")->assertSessionHasNoErrors();
        $log = Activity::where('service_request_id', $r->id)->where('action', 'stage_started')->latest('id')->value('description');
        $this->assertStringContainsString('oleh superadmin Rina Superadmin untuk '.$this->team('INFRA-DEP')->name, $log);
        // Keterangan tidak menempel ke permintaan berikutnya.
        $this->as('uji.beban@spbe.test');
        $this->post("/tahap/{$this->st($r, 'beban')->id}/accept");
        $this->assertStringNotContainsString('superadmin', Activity::where('action', 'stage_started')->latest('id')->value('description'));
    }

    public function test_admin_website_mengatur_keanggotaan_akun(): void
    {
        // docs/19: akun internal butuh kewenangan yang diwariskan superadmin.
        $this->u('adminweb@spbe.test')->capabilities()->create(['capability' => 'akun_internal.kelola']);
        $this->as('adminweb@spbe.test');
        $this->post('/admin/pengguna', [
            'name' => 'Fitri Handayani', 'email' => 'fitri@spbe.test', 'role' => 'pegawai', 'is_active' => true,
            'memberships' => [['team_id' => $this->team('KIUF-FUNGSI')->id, 'role' => 'anggota'], ['team_id' => $this->team('PSE')->id, 'role' => 'koordinator']],
        ])->assertSessionHasNoErrors();
        $fitri = $this->u('fitri@spbe.test');
        $this->assertSame([$this->team('KIUF-FUNGSI')->id], $fitri->workTeamIds());
        $this->assertTrue($fitri->isCoordinator());

        $this->put("/admin/pengguna/{$fitri->id}", [
            'name' => 'Fitri Handayani', 'email' => 'fitri@spbe.test', 'role' => 'pegawai', 'is_active' => true,
            'memberships' => [['team_id' => $this->team('VER')->id, 'role' => 'anggota']],
        ])->assertSessionHasNoErrors();
        $fitri = $this->u('fitri@spbe.test');
        $this->assertTrue($fitri->isVerifier());
        $this->assertFalse($fitri->isCoordinator());

        // Jenis akun selain pegawai tidak menyimpan keanggotaan; tim ganda ditolak.
        $this->put("/admin/pengguna/{$fitri->id}", ['name' => 'Fitri', 'email' => 'fitri@spbe.test', 'role' => 'pimpinan', 'is_active' => true,
            'memberships' => [['team_id' => $this->team('VER')->id, 'role' => 'anggota']]]);
        $this->assertSame(0, TeamMembership::where('user_id', $fitri->id)->count());
        $this->put("/admin/pengguna/{$fitri->id}", ['name' => 'Fitri', 'email' => 'fitri@spbe.test', 'role' => 'pegawai', 'is_active' => true,
            'memberships' => [['team_id' => $this->team('PSE')->id, 'role' => 'anggota'], ['team_id' => $this->team('PSE')->id, 'role' => 'koordinator']]])
            ->assertSessionHasErrors('memberships.1.team_id');

        // Admin website tidak boleh mengubah akun superadmin.
        $sa = $this->u('superadmin@spbe.test');
        $this->put("/admin/pengguna/{$sa->id}", ['name' => 'X', 'email' => $sa->email, 'role' => 'superadmin', 'is_active' => true])->assertSessionHasErrors('role');
    }

    public function test_dasar_sk_dan_peringatan_tim_tanpa_anggota(): void
    {
        $this->as('adminweb@spbe.test');
        $t = $this->team('PSE');
        $this->put("/tim/{$t->id}", ['code' => 'PSE', 'name' => $t->name, 'color' => $t->color, 'sk_number' => '800/45/V.25/2026', 'sk_date' => '2026-11-03'])->assertSessionHasNoErrors();
        $this->assertSame('800/45/V.25/2026', $t->fresh()->sk_number);

        $this->u('infra@spbe.test')->update(['is_active' => false]);
        $issues = app(DefinitionValidator::class)->validate(Service::where('code', 'APP')->firstOrFail()->activeVersion->definition);
        $this->assertTrue(collect($issues)->contains(fn ($i) => str_contains($i['message'], $this->team('INFRA-DEP')->name.' belum punya anggota aktif')));
    }

    public function test_tim_tanpa_anggota_notifikasi_ke_koordinator(): void
    {
        $r = $this->request();
        $this->u('infra@spbe.test')->update(['is_active' => false]);
        \App\Workflow\Notifier::team($this->team('INFRA-DEP')->id, $r, 'Uji', 'Isi');
        $this->assertTrue($this->u('koordinator.infra@spbe.test')->notifications()->where('data', 'like', '%Uji%')->exists());
    }

    public function test_pengalih_akun_demo_dikelompokkan(): void
    {
        config(['portal.demo_login' => true]);
        $this->as('opd.bkd@spbe.test');
        $this->get('/beranda')->assertInertia(fn (Assert $p) => $p->where('auth.demo_accounts', fn ($list) => collect($list)->firstWhere('email', 'koordinator.kiuf@spbe.test')['group'] === 'Pimpinan dan koordinator'
            && collect($list)->firstWhere('email', 'koordinator.infra@spbe.test')['group'] === 'Tim layanan'
            && collect($list)->firstWhere('email', 'verifikasi@spbe.test')['group'] === 'Tim Verifikasi'));
        config(['portal.demo_login' => false]);
        $this->get('/beranda')->assertInertia(fn (Assert $p) => $p->where('auth.demo_accounts', []));
    }
}
