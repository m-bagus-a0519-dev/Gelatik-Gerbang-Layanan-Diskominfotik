<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Opd;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SiteSetting;
use App\Models\User;
use App\Notifications\PortalMail;
use App\Support\AccountMail;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pendaftaran mandiri, konfirmasi email, lupa sandi, konfigurasi email, dan pembersihan akun (docs/18 bagian B). */
class RegistrationTest extends TestCase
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
        $this->withoutDefer();
        Notification::fake();
    }

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'Budi Santoso', 'email' => 'Budi@Contoh.com', 'phone' => '0812 0000 1111', 'opd_id' => Opd::value('id'), 'nip' => '', 'title' => '',
            'password' => 'rahasia-saya', 'password_confirmation' => 'rahasia-saya', 'consent' => true];
    }

    private function register(array $over = []): User
    {
        $this->switchOn('pendaftaran_mandiri');
        $this->post('/daftar', $this->form($over))->assertRedirect('/konfirmasi-email');

        return User::where('email', mb_strtolower($over['email'] ?? 'budi@contoh.com'))->firstOrFail();
    }

    private function linkSentTo(User $u): string
    {
        $url = null;
        Notification::assertSentTo($u, PortalMail::class, function (PortalMail $m) use (&$url) {
            $url = $m->actionUrl;

            return true;
        });

        return substr($url, strlen(url('/')));
    }

    public function test_sakelar_mati_berarti_tidak_ada_pendaftaran(): void
    {
        $this->get('/daftar')->assertNotFound();
        $this->post('/daftar', $this->form())->assertNotFound();
        $this->assertNull(User::where('email', 'budi@contoh.com')->first());
    }

    public function test_pendaftar_harus_konfirmasi_email_lalu_bisa_mengajukan_tetapi_belum_terverifikasi(): void
    {
        $u = $this->register();
        $this->assertAuthenticatedAs($u);
        $this->assertSame('opd', $u->role->value);
        $this->assertNull($u->email_verified_at);
        $code = Service::whereNotNull('active_version_id')->value('code');
        foreach (['/beranda', '/layanan', "/layanan/{$code}/ajukan", '/permohonan'] as $url) {
            $this->get($url)->assertRedirect('/konfirmasi-email');
        }
        $this->post("/layanan/{$code}/ajukan", ['title' => 'x'])->assertRedirect('/konfirmasi-email');
        $this->assertSame(0, ServiceRequest::where('user_id', $u->id)->count());

        $this->get($this->linkSentTo($u))->assertRedirect('/beranda');
        $u->refresh();
        $this->assertNotNull($u->email_verified_at);
        $this->assertNull($u->verified_at);
        $this->assertFalse($u->is_opd_admin);
        $this->actingAs($u)->get('/beranda')->assertOk();
        $this->actingAs($u)->get("/layanan/{$code}/ajukan")->assertOk();
    }

    public function test_tautan_konfirmasi_yang_diubah_kedaluwarsa_atau_milik_akun_lain_ditolak(): void
    {
        $u = $this->register();
        $link = $this->linkSentTo($u);
        auth()->logout();
        $other = $this->register(['email' => 'lain@contoh.com']);
        auth()->logout();
        $this->get(str_replace("/{$u->id}/", "/{$other->id}/", $link))->assertRedirect('/login');
        $this->get(preg_replace('/signature=.{4}/', 'signature=0000', $link))->assertRedirect('/login');
        $this->travel(AccountMail::CONFIRM_HOURS + 1)->hours();
        $this->get($link)->assertRedirect('/login');
        $this->assertNull($u->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_isian_pendaftaran_diperiksa_dan_hak_tidak_bisa_diselipkan(): void
    {
        $this->switchOn('pendaftaran_mandiri');
        foreach (['consent' => false, 'nip' => '123', 'opd_id' => 999999, 'email' => 'OPD.BKD@spbe.test', 'password' => 'pendek', 'phone' => 'abc'] as $k => $v) {
            $this->post('/daftar', $this->form([$k => $v]))->assertSessionHasErrors($k);
        }
        $u = $this->register(['role' => 'superadmin', 'is_opd_admin' => true, 'verified_at' => now(), 'email_verified_at' => now(), 'nip' => '19900101 201501 1 001']);
        $this->assertSame('opd', $u->role->value);
        $this->assertFalse($u->is_opd_admin);
        $this->assertNull($u->verified_at);
        $this->assertNull($u->email_verified_at);
        $this->assertSame('199001012015011001', $u->nip);
    }

    public function test_lupa_sandi_menjawab_sama_dan_tautannya_sekali_pakai(): void
    {
        $u = $this->u('opd.bkd');
        $known = $this->post('/sandi/lupa', ['email' => $u->email])->getSession()->get('success');
        $unknown = $this->post('/sandi/lupa', ['email' => 'tidakada@contoh.com'])->getSession()->get('success');
        $this->assertSame($known, $unknown);
        $link = $this->linkSentTo($u);
        $this->get($link)->assertOk();
        preg_match('#/sandi/baru/([^?]+)#', $link, $m);
        $body = ['token' => $m[1], 'email' => $u->email, 'password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1'];
        $this->post('/sandi/baru', ['token' => 'palsu'] + $body)->assertSessionHasErrors('password');
        $this->post('/sandi/baru', $body)->assertRedirect('/login');
        $this->assertTrue(Hash::check('sandi-baru-1', $u->fresh()->password));
        $this->post('/sandi/baru', ['password' => 'sandi-lain-2', 'password_confirmation' => 'sandi-lain-2'] + $body)->assertSessionHasErrors('password');

        $off = $this->u('opd.bappeda');
        $off->update(['is_active' => false]);
        $this->post('/sandi/lupa', ['email' => $off->email]);
        Notification::assertNotSentTo($off, PortalMail::class);
    }

    public function test_tautan_email_di_produksi_selalu_memakai_app_url(): void
    {
        config(['app.url' => 'https://layanan.contoh.go.id']);
        $this->app['env'] = 'production';
        AccountMail::confirmation($this->u('opd.bkd'));
        $this->app['env'] = 'testing';
        Notification::assertSentTo($this->u('opd.bkd'), PortalMail::class, fn (PortalMail $m) => str_starts_with($m->actionUrl, 'https://layanan.contoh.go.id/konfirmasi-email/'));
    }

    public function test_konfigurasi_email_hanya_superadmin_dan_sandinya_tidak_pernah_dikirim_ke_peramban(): void
    {
        $d = ['host' => 'smtp.contoh.go.id', 'port' => 587, 'encryption' => 'tls', 'username' => 'spbe', 'password' => 'S4ndi-SMTP', 'from_address' => 'spbe@contoh.go.id', 'from_name' => 'Portal'];
        $this->actingAs($this->u('adminweb'))->get('/admin/email')->assertForbidden();
        $this->actingAs($this->u('adminweb'))->put('/admin/email', $d)->assertForbidden();
        $sa = $this->u('superadmin');
        $this->actingAs($sa)->put('/admin/email', $d)->assertSessionHasNoErrors();

        $html = $this->actingAs($sa)->get('/admin/email')->assertOk()->getContent();
        $this->assertStringNotContainsString('S4ndi-SMTP', $html);
        $this->assertStringNotContainsString('S4ndi-SMTP', (string) SiteSetting::find('mail_password')->value);
        $this->assertStringNotContainsString('S4ndi-SMTP', Activity::pluck('description')->implode(' '));
        $this->assertSame('portal', MailSettings::mailer());
        $this->assertSame('S4ndi-SMTP', config('mail.mailers.portal.password'));

        // Sandi kosong = tetap; setelan berubah = perlu diuji ulang.
        MailSettings::markTested();
        $this->actingAs($sa)->put('/admin/email', ['password' => '', 'port' => 465, 'encryption' => 'ssl'] + $d)->assertSessionHasNoErrors();
        MailSettings::mailer();
        $this->assertSame('S4ndi-SMTP', config('mail.mailers.portal.password'));
        $this->assertSame('smtps', config('mail.mailers.portal.scheme'));
        $this->assertNull(MailSettings::testedAt());
        $this->actingAs($sa)->post('/admin/email/uji', ['to' => 'saya@contoh.go.id'])->assertSessionHas('success');
        $this->assertNotNull(MailSettings::testedAt());
    }

    public function test_email_portal_bisa_dirender(): void
    {
        $mail = (new PortalMail('Judul', ['Baris <b>satu</b>'], 'Tombol', 'https://contoh.go.id/x?a=1&b=2', 'Penutup'))->toMail($this->u('opd.bkd'));
        $html = (string) $mail->render();
        $this->assertStringContainsString('Baris &lt;b&gt;satu', $html);
        $this->assertStringContainsString('Tombol', $html);
        $this->assertStringContainsString('https://contoh.go.id/x?a=1&b=2', view('mail.portal-text', $mail->viewData)->render());
    }

    public function test_tandai_spam_menghapus_atau_menonaktifkan(): void
    {
        $opd = Opd::value('id');
        $mk = fn (string $n) => User::create(['name' => $n, 'email' => "{$n}@contoh.com", 'role' => 'opd', 'opd_id' => $opd, 'password' => 'password', 'email_verified_at' => now()]);
        [$kosong, $berisi] = [$mk('kosong'), $mk('berisi')];
        $svc = Service::whereNotNull('active_version_id')->first();
        ServiceRequest::create(['service_id' => $svc->id, 'service_version_id' => $svc->active_version_id, 'opd_id' => $opd, 'user_id' => $berisi->id, 'title' => 'x']);
        $adminOpd = $this->u('opd.bkd');
        $pegawai = $this->u('verifikasi');
        $ids = [$kosong->id, $berisi->id, $adminOpd->id, $pegawai->id];

        $this->actingAs($pegawai)->post('/admin/akun-opd/spam', ['ids' => $ids])->assertForbidden();
        $this->actingAs($this->u('adminweb'))->post('/admin/akun-opd/spam', ['ids' => $ids])->assertSessionHas('success');
        $this->assertNull($kosong->fresh());
        $this->assertFalse($berisi->fresh()->is_active);
        $this->assertTrue($adminOpd->fresh()->is_active);
        $this->assertTrue($pegawai->fresh()->is_active);
        $this->assertStringNotContainsString('kosong@contoh.com', Activity::pluck('description')->implode(' '));
    }

    public function test_pendaftar_tanpa_konfirmasi_dihapus_setelah_tujuh_hari(): void
    {
        $lama = $this->register();
        auth()->logout();
        $this->travel(8)->days();
        $baru = $this->register(['email' => 'baru@contoh.com']);
        $sebelum = User::count();
        $this->artisan('portal:bersihkan-pendaftar')->assertSuccessful();
        $this->assertNull($lama->fresh());
        $this->assertNotNull($baru->fresh());
        $this->assertSame($sebelum - 1, User::count());
    }

    public function test_penolakan_identitas_mengabari_admin_website_tanpa_menonaktifkan_akun(): void
    {
        $r = ServiceRequest::where('status', 'verifikasi')->firstOrFail();
        $stage = $r->stages()->where('type', 'verification')->first();
        $this->actingAs($this->u('verifikasi'))->post("/tahap/{$stage->id}/reject", ['note' => 'Bukan pegawai OPD itu', 'invalid_identity' => true])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', $r->fresh()->status);
        $this->assertTrue($r->user->fresh()->is_active);
        Notification::assertSentTo($this->u('adminweb'), \App\Notifications\PortalNotification::class, fn ($n) => str_contains($n->title, 'Identitas pemohon diragukan'));
    }
}
