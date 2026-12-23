<?php

namespace Tests\Feature;

use App\Enums\Capability;
use App\Models\Activity;
use App\Models\Opd;
use App\Models\SupervisionScope;
use App\Models\Team;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Kewenangan, pewarisan, pengelolaan akun menurut jenisnya, dan kata sandi (docs/19). */
class CapabilityTest extends TestCase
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

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function grant(string ...$codes)
    {
        return $this->actingAs($this->u('superadmin'))->put("/admin/pengguna/{$this->u('adminweb')->id}/kewenangan", ['capabilities' => $codes]);
    }

    private function fields(User $u, array $over = []): array
    {
        return $over + ['name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'title' => $u->title, 'opd_id' => $u->opd_id, 'is_active' => true,
            'memberships' => $u->memberships->map(fn ($m) => ['team_id' => $m->team_id, 'role' => $m->role])->all()];
    }

    private function navKeys(User $u): array
    {
        return array_column(Access::nav($u->fresh()), 'key');
    }

    public function test_admin_website_tanpa_warisan_tidak_masuk_halaman_teknis(): void
    {
        $admin = $this->u('adminweb');
        foreach (['/admin/identitas', '/admin/sakelar', '/admin/audit'] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
        foreach (['/penyusun', '/tim', '/admin/pengguna'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->assertSame([], array_intersect(['identitas', 'sakelar', 'audit'], $this->navKeys($admin)));
    }

    public function test_warisan_membuka_halaman_dan_menu_lalu_pencabutan_langsung_menutupnya(): void
    {
        $admin = $this->u('adminweb');
        $this->grant('tampilan.kelola')->assertSessionHasNoErrors();
        $this->actingAs($admin->fresh())->get('/admin/identitas')->assertOk();
        $this->actingAs($admin->fresh())->get('/admin/sakelar')->assertForbidden();
        $this->assertContains('identitas', $this->navKeys($admin));
        $this->assertStringContainsString('identitas portal', Activity::where('action', 'capability')->latest('id')->value('description'));

        $this->grant()->assertSessionHasNoErrors();
        $this->actingAs($admin->fresh())->get('/admin/identitas')->assertForbidden();
        $this->assertNotContains('identitas', $this->navKeys($admin));
        $this->assertStringContainsString('dicabut', Activity::where('action', 'capability')->latest('id')->value('description'));
    }

    public function test_pewarisan_yang_tidak_sah_ditolak(): void
    {
        $this->grant('sakelar.kelola')->assertSessionHasErrors('capabilities.0');
        $sa = $this->u('superadmin');
        foreach (['verifikasi', 'pimpinan', 'opd.bkd', 'superadmin'] as $name) {
            $this->actingAs($sa)->put("/admin/pengguna/{$this->u($name)->id}/kewenangan", ['capabilities' => ['audit.lihat']])->assertSessionHasErrors('capabilities');
        }
        // Penerima warisan tidak bisa mewariskan, juga tidak kepada dirinya sendiri.
        $this->grant('akun_internal.kelola', 'audit.lihat');
        $admin = $this->u('adminweb');
        $this->actingAs($admin)->put("/admin/pengguna/{$admin->id}/kewenangan", ['capabilities' => ['tampilan.kelola']])->assertForbidden();
        // Kewenangan yang tersimpan pada akun bukan admin website tidak berlaku.
        $pegawai = $this->u('verifikasi');
        $pegawai->capabilities()->create(['capability' => Capability::Audit]);
        $this->actingAs($pegawai->fresh())->get('/admin/audit')->assertForbidden();
    }

    public function test_warisan_gugur_saat_nonaktif_atau_ganti_jenis(): void
    {
        $sa = $this->u('superadmin');
        $admin = $this->u('adminweb');
        foreach ([['is_active' => false], ['role' => 'pimpinan']] as $change) {
            $this->grant('audit.lihat');
            $this->actingAs($sa)->put("/admin/pengguna/{$admin->id}", $this->fields($admin->fresh(), $change))->assertSessionHasNoErrors();
            $this->assertSame(0, $admin->capabilities()->count());
            $this->actingAs($sa)->put("/admin/pengguna/{$admin->id}", $this->fields($admin->fresh(), ['role' => 'admin_web']))->assertSessionHasNoErrors();
            $this->assertFalse($admin->fresh()->hasCapability(Capability::Audit));
        }
    }

    public function test_admin_website_hanya_mengelola_akun_opd(): void
    {
        $admin = $this->u('adminweb');
        $opd = $this->u('opd.bkd');
        $this->actingAs($admin)->get('/admin/pengguna')->assertInertia(fn (Assert $p) => $p->where('onlyOpd', true)
            ->where('users.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['role'] === 'opd')));
        // Penyaring tidak bisa dipakai mengintip akun lain.
        $this->actingAs($admin)->get('/admin/pengguna?role=superadmin')->assertInertia(fn (Assert $p) => $p
            ->where('users.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['role'] === 'opd')));

        foreach (['pegawai', 'pimpinan', 'admin_web', 'superadmin'] as $role) {
            $this->actingAs($admin)->post('/admin/pengguna', ['name' => 'X', 'email' => 'x@spbe.test', 'role' => $role])->assertSessionHasErrors('role');
            $this->actingAs($admin)->put("/admin/pengguna/{$opd->id}", $this->fields($opd, ['role' => $role]))->assertSessionHasErrors('role');
        }
        // Akun internal tidak bisa "diturunkan" menjadi OPD atau diganti sandinya.
        $pegawai = $this->u('verifikasi');
        $this->actingAs($admin)->put("/admin/pengguna/{$pegawai->id}", $this->fields($pegawai, ['role' => 'opd', 'opd_id' => $opd->opd_id, 'password' => 'rahasia123']))->assertSessionHasErrors('role');
        $this->assertSame('opd', $opd->fresh()->role->value);
        $this->assertSame('pegawai', $pegawai->fresh()->role->value);
        $this->assertTrue(Hash::check('password', $pegawai->fresh()->password));
        $this->assertNull(User::where('email', 'x@spbe.test')->first());

        $this->actingAs($admin)->put("/admin/pengguna/{$opd->id}", $this->fields($opd, ['title' => 'Kasubbag']))->assertSessionHasNoErrors();
        $this->assertSame('Kasubbag', $opd->fresh()->title);
    }

    public function test_pemegang_akun_internal_tidak_menyentuh_admin_dan_superadmin(): void
    {
        $this->grant('akun_internal.kelola');
        $admin = $this->u('adminweb');
        $lain = User::create(['name' => 'Admin Lain', 'email' => 'lain@spbe.test', 'role' => 'admin_web', 'password' => 'password']);
        foreach ([$admin, $lain, $this->u('superadmin')] as $target) {
            $this->actingAs($admin)->put("/admin/pengguna/{$target->id}", $this->fields($target, ['name' => 'Diubah']))->assertSessionHasErrors('role');
            $this->assertNotSame('Diubah', $target->fresh()->name);
        }
        $this->actingAs($admin)->post('/admin/pengguna', ['name' => 'Pegawai Baru', 'email' => 'baru@spbe.test', 'role' => 'pegawai',
            'memberships' => [['team_id' => Team::where('code', 'IDS')->value('id'), 'role' => 'anggota']], 'supervision_mode' => 'all'])->assertSessionHasNoErrors();
        $this->assertFalse($this->u('baru')->isSupervisor(), 'Tanpa pengawasan.kelola, lingkup dari isian diabaikan');
    }

    public function test_menyimpan_akun_tanpa_kewenangan_pengawasan_tidak_menghapus_lingkup(): void
    {
        $this->grant('akun_internal.kelola');
        $kabid = $this->u('kabid.tik');
        $before = SupervisionScope::where('user_id', $kabid->id)->pluck('bidang')->all();
        $this->assertNotSame([], $before);
        $this->actingAs($this->u('adminweb'))->put("/admin/pengguna/{$kabid->id}", $this->fields($kabid, ['title' => 'Kabid', 'supervision_mode' => 'none']))->assertSessionHasNoErrors();
        $this->assertSame($before, SupervisionScope::where('user_id', $kabid->id)->pluck('bidang')->all());

        $this->grant('akun_internal.kelola', 'pengawasan.kelola');
        $this->actingAs($this->u('adminweb'))->put("/admin/pengguna/{$kabid->id}", $this->fields($kabid, ['supervision_mode' => 'none']))->assertSessionHasNoErrors();
        $this->assertSame(0, SupervisionScope::where('user_id', $kabid->id)->count());
    }

    public function test_sandi_awal_acak_dan_ditampilkan_sekali(): void
    {
        $admin = $this->u('adminweb');
        $this->actingAs($admin)->post('/admin/pengguna', ['name' => 'Operator', 'email' => 'operator@spbe.test', 'role' => 'opd', 'opd_id' => Opd::value('id')])
            ->assertSessionHasNoErrors()->assertSessionHas('credential');
        $pass = session('credential')['password'];
        $u = $this->u('operator');
        $this->assertTrue(Hash::check($pass, $u->password));
        $this->assertFalse(Hash::check('password', $u->password));
        $this->assertStringNotContainsString($pass, Activity::pluck('description')->implode(' '));

        $this->actingAs($admin)->put("/admin/pengguna/{$u->id}", $this->fields($u, ['random_password' => true]))->assertSessionHas('credential');
        $this->assertFalse(Hash::check($pass, $u->fresh()->password));
    }

    public function test_ganti_sandi_sendiri(): void
    {
        $u = $this->u('opd.bkd');
        $send = fn (array $d) => $this->actingAs($u->fresh())->put('/akun/sandi', $d);
        $send(['current_password' => 'salah', 'password' => 'sandibaru1', 'password_confirmation' => 'sandibaru1'])->assertSessionHasErrors('current_password');
        $send(['current_password' => 'password', 'password' => 'sandibaru1', 'password_confirmation' => 'beda'])->assertSessionHasErrors('password');
        $send(['current_password' => 'password', 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $u->fresh()->password));
        $send(['current_password' => 'password', 'password' => 'sandibaru1', 'password_confirmation' => 'sandibaru1'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('sandibaru1', $u->fresh()->password));
    }
}
