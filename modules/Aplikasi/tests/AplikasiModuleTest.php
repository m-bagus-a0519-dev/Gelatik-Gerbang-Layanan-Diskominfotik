<?php

namespace Modules\Aplikasi\Tests;

use App\Integration\ApiKeys;
use App\Models\Activity;
use App\Models\ApiCall;
use App\Models\ApiKey;
use App\Models\PushSubscription;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Workflow\WorkflowTestCase;

/** API Aplikasi: kunci, login, token berputar, paket fitur, dan hak yang sama dengan web (docs/22 §5). */
class AplikasiModuleTest extends WorkflowTestCase
{
    private const BASE = '/api/aplikasi/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutDefer();
        $this->switchOn('modul_aplikasi');
    }

    private function key(array $packages = ['penuh'], array $extra = []): string
    {
        return ApiKeys::issue('aplikasi', ['name' => 'Aplikasi uji', 'packages' => $packages, 'rate_per_minute' => 600] + $extra)[1];
    }

    private function app(string $key, ?string $token = null, array $headers = []): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withHeaders(['X-Kunci-Aplikasi' => $key, 'Accept' => 'application/json'] + ($token ? ['Authorization' => "Bearer {$token}"] : []) + $headers);
    }

    private function signIn(string $key, string $who): array
    {
        return $this->app($key)->postJson(self::BASE.'/masuk', ['email' => "{$who}@spbe.test", 'password' => 'password', 'perangkat' => 'Pixel 9', 'versi' => '1.0.0'])->assertOk()->json();
    }

    private function web(string $who): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->actingAs(User::where('email', "{$who}@spbe.test")->firstOrFail());
    }

    /** Data halaman web tanpa bungkus bersama, untuk dibandingkan dengan jawaban API. */
    private function props(TestResponse $res): array
    {
        $shared = ['errors', 'app', 'auth', 'notifications', 'features', 'slots', 'upload', 'flash', 'hero'];

        return array_diff_key(json_decode(json_encode($res->viewData('page')['props']), true), array_flip($shared));
    }

    public function test_modul_mati_404_dan_kunci_saja_tidak_membuka_data(): void
    {
        $key = $this->key();
        foreach (['/saya', '/fitur', '/permohonan', '/beranda', '/lampiran/1', '/admin/pengguna'] as $path) {
            $this->app($key)->getJson(self::BASE.$path)->assertUnauthorized();
        }
        $this->app('spbe_app_salah')->getJson(self::BASE.'/info')->assertUnauthorized();
        $this->app($key)->getJson(self::BASE.'/info')->assertOk()->assertJsonPath('paket', ['penuh']);
        // Kunci modul lain tidak berlaku di sini.
        $bot = ApiKeys::issue('layanan', ['name' => 'Bot', 'level' => 6])[1];
        $this->app($bot)->getJson(self::BASE.'/info')->assertUnauthorized();
        \App\Models\FeatureSwitch::where('key', 'modul_aplikasi')->first()->update(['status' => 'inactive']);
        $this->app($key)->getJson(self::BASE.'/info')->assertNotFound();
        $this->app($key)->getJson(self::BASE.'/permohonan')->assertNotFound();
    }

    public function test_versi_minimum_dan_kunci_ditangguhkan(): void
    {
        $key = $this->key(extra: ['min_version' => '1.2.0']);
        $this->app($key, null, ['X-Versi-Aplikasi' => '1.1.9'])->getJson(self::BASE.'/info')->assertStatus(426)->assertJsonPath('kode', 'perbarui');
        $this->app($key, null, ['X-Versi-Aplikasi' => '1.10.0'])->getJson(self::BASE.'/info')->assertOk();
        $t = $this->signIn($key, 'opd.dinkes');
        ApiKey::query()->update(['suspended_at' => now()]);
        $this->app($key, $t['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized();
    }

    public function test_masuk_ditolak_dan_dikunci_setelah_gagal_berulang(): void
    {
        $key = $this->key();
        $try = fn (string $email, string $pass) => $this->app($key)->postJson(self::BASE.'/masuk', ['email' => $email, 'password' => $pass, 'perangkat' => 'HP']);
        $u = User::where('email', 'opd.dinkes@spbe.test')->first();
        $u->update(['email_verified_at' => null]);
        $try($u->email, 'password')->assertForbidden();
        $u->update(['is_active' => false, 'email_verified_at' => now()]);
        $try($u->email, 'password')->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $try('opd.bkd@spbe.test', 'salah')->assertUnprocessable();
        }
        $try('opd.bkd@spbe.test', 'password')->assertStatus(429);
        $this->travel(16)->minutes();
        $try('opd.bkd@spbe.test', 'password')->assertOk();
    }

    public function test_token_habis_diputar_dan_pemakaian_ulang_mengeluarkan_perangkat(): void
    {
        $key = $this->key();
        $a = $this->signIn($key, 'opd.dinkes');
        $this->app($key, $a['access_token'])->getJson(self::BASE.'/saya')->assertOk()->assertJsonPath('pengguna.email', 'opd.dinkes@spbe.test');
        // Token milik kunci lain tidak berlaku.
        $this->app($this->key(), $a['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized();

        $this->travel(61)->minutes();
        $this->app($key, $a['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized()->assertJsonPath('kode', 'token_habis');
        $b = $this->app($key)->postJson(self::BASE.'/segarkan', ['refresh_token' => $a['refresh_token']])->assertOk()->json();
        $this->app($key, $b['access_token'])->getJson(self::BASE.'/saya')->assertOk();

        // Token palsu tidak mengeluarkan siapa pun; token lama yang asli mengeluarkan perangkatnya.
        $this->app($key)->postJson(self::BASE.'/segarkan', ['refresh_token' => $b['perangkat_id'].'.tebak.tebak'])->assertUnauthorized();
        $this->app($key, $b['access_token'])->getJson(self::BASE.'/saya')->assertOk();
        $this->app($key)->postJson(self::BASE.'/segarkan', ['refresh_token' => $a['refresh_token']])->assertUnauthorized();
        $this->app($key, $b['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized();
        $this->app($key)->postJson(self::BASE.'/segarkan', ['refresh_token' => $b['refresh_token']])->assertUnauthorized();
    }

    public function test_keluar_akun_mati_dan_ganti_sandi_mencabut_token(): void
    {
        $key = $this->key();
        $t = $this->signIn($key, 'opd.dinkes');
        $this->app($key, $t['access_token'])->postJson(self::BASE.'/akun/push', ['platform' => 'android', 'endpoint' => 'fcm-1'])->assertOk();
        $this->assertSame($t['perangkat_id'], PushSubscription::sole()->user_device_id);
        $this->app($key, $t['access_token'])->postJson(self::BASE.'/keluar')->assertOk();
        $this->assertSame(0, PushSubscription::count());
        $this->app($key, $t['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized();

        $t = $this->signIn($key, 'opd.dinkes');
        $this->app($key, $t['access_token'])->putJson(self::BASE.'/akun/sandi', ['current_password' => 'password', 'password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1'])->assertOk();
        $this->app($key, $t['access_token'])->getJson(self::BASE.'/saya')->assertUnauthorized();
        $this->assertSame(0, UserDevice::count());
    }

    /** Halaman yang sama harus berisi data yang sama persis untuk setiap peran. */
    public function test_paritas_data_web_dan_api_per_peran(): void
    {
        $this->freezeTime();
        $r = $this->submit('SUB', 'opd.dinkes@spbe.test');
        $key = $this->key();
        $pages = ['/beranda', '/permohonan', "/permohonan/{$r->id}", '/notifikasi', '/pemberitahuan', '/tim', '/paket', '/layanan', '/layanan/SUB/ajukan', '/penyusun', '/admin/pengguna', '/admin/sakelar', '/admin/akses-api', '/titipan', '/admin/audit'];
        foreach (['opd.dinkes', 'opd.dinkes2', 'opd.bkd', 'verifikasi', 'infra', 'pimpinan', 'koordinator.kiuf', 'adminweb', 'superadmin'] as $who) {
            $token = $this->signIn($key, $who)['access_token'];
            foreach ($pages as $page) {
                $web = $this->web($who)->get($page);
                $api = $this->app($key, $token)->getJson(self::BASE.$page);
                $this->assertSame($web->status(), $api->status(), "{$who} {$page}");
                if ($web->status() === 200) {
                    $this->assertEquals($this->props($web), $api->json('data'), "{$who} {$page}");
                    $this->assertSame($web->viewData('page')['component'], $api->json('halaman'));
                }
            }
        }
    }

    public function test_mengajukan_lewat_aplikasi_sama_dengan_web(): void
    {
        $key = $this->key(['opd']);
        $token = $this->signIn($key, 'opd.bkd')['access_token'];
        $service = Service::where('code', 'SUB')->firstOrFail();
        $this->app($key, $token)->postJson(self::BASE.'/layanan/SUB/ajukan', ['title' => ''])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
        $res = $this->app($key, $token)->post(self::BASE.'/layanan/SUB/ajukan', $this->applyData($service));
        $res->assertOk()->assertJsonStructure(['message', 'tujuan']);
        $r = ServiceRequest::latest('id')->first();
        $this->assertSame("/permohonan/{$r->id}", explode('?', $res->json('tujuan'))[0]);
        $this->assertSame('verifikasi', $r->status);
        $this->assertSame('Aplikasi uji', Activity::where('service_request_id', $r->id)->latest('id')->first()->meta['via']);
        $this->assertTrue(ApiCall::where('module', 'aplikasi')->where('user_id', $r->user_id)->where('action', 'like', 'POST%ajukan')->exists());
        // Berkas diunduh dengan hak yang sama; OPD lain ditolak.
        $file = $r->attachments()->first() ?? \App\Models\Attachment::latest('id')->first();
        $this->app($key, $token)->get(self::BASE."/lampiran/{$file->id}")->assertOk();
        $other = $this->signIn($key, 'opd.dinkes')['access_token'];
        $this->app($key, $other)->getJson(self::BASE."/lampiran/{$file->id}")->assertForbidden();
        $this->app($key, $other)->getJson(self::BASE."/permohonan/{$r->id}")->assertForbidden();
    }

    private function applyData(Service $service): array
    {
        $item = \App\Models\PackageItem::where('name', 'Subdomain baru')->firstOrFail();

        return ['title' => 'Subdomain dari aplikasi',
            'cards' => ['s_surat' => ['ringkasan' => 'Ringkasan']], 'files' => ['s_surat' => ['surat' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf')]],
            'items' => [['package_item_id' => $item->id, 'stage_key' => 'dns', 'data' => ['subdomain' => 'uji']]]];
    }

    public function test_hak_tindakan_sama_dengan_web(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes@spbe.test');
        $ver = $r->stages()->where('type', 'verification')->firstOrFail();
        $key = $this->key();
        // Pengawas dan OPD tidak bisa mengerjakan langkah; rekan satu OPD tidak melihat permohonan orang lain.
        foreach (['pimpinan', 'opd.dinkes', 'infra'] as $who) {
            $this->app($key, $this->signIn($key, $who)['access_token'])->postJson(self::BASE."/tahap/{$ver->id}/verify")->assertForbidden();
        }
        $this->app($key, $this->signIn($key, 'opd.dinkes2')['access_token'])->getJson(self::BASE."/permohonan/{$r->id}")->assertForbidden();
        $this->app($key, $this->signIn($key, 'verifikasi')['access_token'])->postJson(self::BASE."/tahap/{$ver->id}/verify")->assertOk();
        $this->assertSame('done', $ver->fresh()->status);
    }

    public function test_paket_membatasi_walau_superadmin(): void
    {
        $key = $this->key(['opd']);
        $token = $this->signIn($key, 'superadmin')['access_token'];
        foreach (['/admin/pengguna', '/admin/sakelar', '/penyusun', '/tim', '/beranda', '/titipan'] as $path) {
            $this->app($key, $token)->getJson(self::BASE.$path)->assertForbidden();
        }
        $this->app($key, $token)->putJson(self::BASE.'/admin/sakelar/1', ['status' => 'active'])->assertForbidden();
        $this->app($key, $token)->getJson(self::BASE.'/permohonan')->assertOk();
        $list = collect($this->app($key, $token)->getJson(self::BASE.'/fitur')->json('data'))->pluck('alamat');
        $this->assertContains('/layanan/{service}/ajukan', $list);
        $this->assertEmpty($list->filter(fn ($p) => str_starts_with($p, '/admin') || str_starts_with($p, '/tahap')));

        $watch = $this->key(['pemantauan']);
        $token = $this->signIn($watch, 'pimpinan')['access_token'];
        $this->app($watch, $token)->getJson(self::BASE.'/beranda')->assertOk()->assertJsonPath('halaman', 'Dashboard/Internal');
        $r = $this->submit('SUB');
        $this->app($watch, $token)->postJson(self::BASE."/permohonan/{$r->id}/pertanyaan", ['kind' => 'teguran', 'message' => 'Segera'])->assertOk();
        $this->app($watch, $token)->postJson(self::BASE.'/pemberitahuan', [])->assertForbidden();
    }

    public function test_rute_di_luar_fitur_tidak_tersedia(): void
    {
        $key = $this->key();
        $token = $this->signIn($key, 'superadmin')['access_token'];
        foreach (['/login', '/', '/api/aplikasi/v1/saya', '/status/abc', '/tidak-ada'] as $path) {
            $this->app($key, $token)->getJson(self::BASE.$path)->assertNotFound();
        }
        $this->app($key, $token)->postJson(self::BASE.'/ganti-akun-demo', ['email' => 'pimpinan@spbe.test'])->assertNotFound();
    }

    public function test_lama_tidak_aktif_meminta_sandi_dan_batas_per_perangkat(): void
    {
        $key = $this->key();
        $t = $this->signIn($key, 'opd.bkd');
        $this->travel(13)->hours();
        $t = $this->app($key)->postJson(self::BASE.'/segarkan', ['refresh_token' => $t['refresh_token']])->json();
        $post = fn () => $this->app($key, $t['access_token'])->post(self::BASE.'/layanan/SUB/ajukan', $this->applyData(Service::where('code', 'SUB')->first()));
        $post()->assertStatus(423)->assertJsonPath('kode', 'butuh_sandi');
        $this->app($key, $t['access_token'])->postJson(self::BASE.'/akun/konfirmasi-sandi', ['password' => 'x'])->assertUnprocessable();
        $this->app($key, $t['access_token'])->postJson(self::BASE.'/akun/konfirmasi-sandi', ['password' => 'password'])->assertOk();
        $post()->assertOk();

        ApiKey::query()->update(['rate_per_minute' => 2]);
        RateLimiter::clear("perangkat:{$t['perangkat_id']}");
        $get = fn (array $tok) => $this->app($key, $tok['access_token'])->getJson(self::BASE.'/saya');
        $get($t)->assertOk();
        $get($t)->assertOk();
        $get($t)->assertStatus(429);
        $get($this->signIn($key, 'opd.dinkes'))->assertOk();
    }

    public function test_hanya_pengelola_api_membuat_kunci_aplikasi(): void
    {
        $data = ['module' => 'aplikasi', 'name' => 'Android', 'rate_per_minute' => 60, 'packages' => ['opd', 'tim'], 'min_version' => '1.0'];
        $this->web('adminweb')->post('/admin/akses-api', $data)->assertForbidden();
        $this->web('superadmin')->post('/admin/akses-api', ['packages' => []] + $data)->assertSessionHasErrors('packages');
        $this->web('superadmin')->post('/admin/akses-api', ['packages' => ['rahasia']] + $data)->assertSessionHasErrors('packages.0');
        $this->web('superadmin')->post('/admin/akses-api', $data)->assertSessionHasNoErrors();
        $this->assertSame(['opd', 'tim'], ApiKey::where('module', 'aplikasi')->sole()->packages);
    }
}
