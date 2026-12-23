<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\PortalMail;
use App\Notifications\PortalNotification;
use App\Push\PushSettings;
use App\Push\WebPush;
use App\Support\Devices;
use App\Support\MailSettings;
use App\Workflow\Notifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Notifikasi perangkat, email cadangan, dan perangkat yang masuk (docs/14 §10). */
class PushTest extends WorkflowTestCase
{
    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    private function subscribe(User $u, string $endpoint = self::ENDPOINT): PushSubscription
    {
        [$public] = WebPush::generateKeys();

        return PushSubscription::create(['user_id' => $u->id, 'platform' => 'web', 'endpoint' => $endpoint, 'endpoint_hash' => hash('sha256', $endpoint), 'p256dh' => $public, 'auth' => WebPush::b64(random_bytes(16))]);
    }

    private function ver(ServiceRequest $r): RequestStage
    {
        return $r->stages()->where('type', 'verification')->firstOrFail();
    }

    /** Contoh resmi RFC 8291 lampiran A: hasil enkripsi harus sama persis. */
    public function test_enkripsi_sesuai_contoh_rfc_8291(): void
    {
        $d = WebPush::unb64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
        $public = WebPush::unb64('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $der = hex2bin('30770201010420').$d.hex2bin('a00a06082a8648ce3d030107a144034200').$public;
        $pem = "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n").'-----END EC PRIVATE KEY-----';
        $body = WebPush::encrypt('When I grow up, I want to be a watermelon',
            WebPush::unb64('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'), WebPush::unb64('BTBZMqHH6r4Tts7J_aSIgg'), [$pem, $public], WebPush::unb64('DGv6ra1nlYgDCS1FRnbzlw'));
        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', WebPush::b64($body));
    }

    public function test_langganan_disimpan_dihapus_dan_alamat_asing_ditolak(): void
    {
        $u = $this->as('opd.dinkes@spbe.test');
        $keys = ['p256dh' => WebPush::generateKeys()[0], 'auth' => 'abcdefghijklmnopqrstuv'];
        $this->postJson('/akun/push', ['platform' => 'web', 'endpoint' => 'https://evil.test/x', 'keys' => $keys])->assertUnprocessable();
        $this->postJson('/akun/push', ['platform' => 'web', 'endpoint' => 'https://fcm.googleapis.com.evil.test/x', 'keys' => $keys])->assertUnprocessable();
        $this->postJson('/akun/push', ['platform' => 'web', 'endpoint' => self::ENDPOINT, 'keys' => $keys])->assertOk();
        $this->assertSame($u->id, PushSubscription::sole()->user_id);

        // HP dipakai bergantian: langganan ikut akun yang terakhir masuk, bukan dobel.
        $other = $this->as('opd.bkd@spbe.test');
        $this->postJson('/akun/push', ['platform' => 'web', 'endpoint' => self::ENDPOINT, 'keys' => $keys])->assertOk();
        $this->assertSame($other->id, PushSubscription::sole()->user_id);
        $this->as('opd.dinkes@spbe.test');
        $this->deleteJson('/akun/push', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, PushSubscription::count());
        $this->as('opd.bkd@spbe.test');
        $this->deleteJson('/akun/push', ['endpoint' => self::ENDPOINT]);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_push_terkirim_terenkripsi_dan_langganan_mati_dihapus(): void
    {
        PushSettings::toggle(true);
        $r = $this->submit('SUB');
        $owner = $r->user;
        $this->subscribe($owner);
        $this->subscribe($owner, self::ENDPOINT.'-lama');
        Http::fake(['*-lama' => Http::response('', 410), '*' => Http::response('', 201)]);
        $this->as('verifikasi@spbe.test');
        Notifier::opd($r, 'Perlu perbaikan berkas', 'Isi rahasia dari tim', 'warning', important: true);

        Http::assertSentCount(2);
        Http::assertSent(fn ($q) => $q->hasHeader('Content-Encoding', 'aes128gcm') && str_starts_with($q->header('Authorization')[0], 'vapid t=') && ! str_contains($q->body(), 'rahasia'));
        $this->assertSame([self::ENDPOINT], PushSubscription::pluck('endpoint')->all());
        $this->assertNotNull(PushSubscription::sole()->last_used_at);
    }

    public function test_isi_ke_perangkat_tanpa_judul_pesan_dan_nama(): void
    {
        Notification::fake();
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->ver($r), 'Surat atas nama Budi belum sah');
        Notification::assertSentTo($r->user, PortalNotification::class, fn ($n) => $n->important && $n->pushTitle() === 'Perlu perbaikan berkas' && $n->pushBody() === "{$r->ticket_no} · {$r->service->name}");
        Notifier::opd($r, 'Kartu ditutup: Data Budi', 'x', push: 'Formulir ditutup tim');
        Notification::assertSentTo($r->user, PortalNotification::class, fn ($n) => $n->pushTitle() === 'Formulir ditutup tim');
    }

    public function test_email_cadangan_hanya_tanpa_perangkat_dan_hanya_yang_penting(): void
    {
        MailSettings::save(['host' => 'smtp.contoh.go.id', 'port' => '587', 'encryption' => 'tls', 'from_address' => 'a@contoh.go.id']);
        PushSettings::setEmailFallback(true);
        PushSettings::toggle(true);
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $sent = [];
        $this->app['events']->listen(\Illuminate\Notifications\Events\NotificationSending::class, function ($e) use (&$sent) {
            if ($e->notification instanceof PortalMail) {
                $sent[] = [$e->notifiable->email, $e->notification->subject];

                return false;
            }
        });
        Notifier::opd($r, 'Berkas lengkap', 'x');
        $this->assertSame([], $sent);
        Notifier::opd($r, 'Perlu klarifikasi', 'x', important: true);
        $this->assertContains([$r->user->email, 'Perlu klarifikasi'], $sent);

        $sent = [];
        Http::fake(['*' => Http::response('', 201)]);
        User::where('opd_id', $r->opd_id)->get()->each(fn ($u) => $this->subscribe($u, self::ENDPOINT.$u->id));
        Notifier::opd($r, 'Perlu klarifikasi', 'x', important: true);
        $this->assertSame([], $sent);
    }

    public function test_setelan_notifikasi_hanya_superadmin(): void
    {
        $this->as('adminweb@spbe.test');
        $this->put('/admin/notifikasi', ['push' => true])->assertForbidden();
        $this->as('superadmin@spbe.test');
        $this->put('/admin/notifikasi', ['push' => true])->assertRedirect();
        $key = PushSettings::publicKey();
        $this->assertSame(65, strlen(WebPush::unb64($key)));
        $this->get('/beranda')->assertSee($key)->assertDontSee('PRIVATE KEY');
        // Dimatikan lalu dinyalakan: kunci tetap, supaya langganan lama tidak hangus.
        $this->put('/admin/notifikasi', ['push' => false]);
        $this->assertNull(PushSettings::publicKey());
        $this->put('/admin/notifikasi', ['push' => true]);
        $this->assertSame($key, PushSettings::publicKey());
    }

    private function loginApp(string $email = 'opd.dinkes@spbe.test'): string
    {
        $res = $this->post('/login', ['email' => $email, 'password' => 'password', 'aplikasi' => true])->assertRedirect('/beranda');

        return $res->getCookie(Devices::COOKIE)->getValue();
    }

    private function newSession(string $token): static
    {
        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->withCookie(Devices::COOKIE, $token);
    }

    public function test_perangkat_diingat_dikeluarkan_dan_token_palsu_ditolak(): void
    {
        $this->post('/login', ['email' => 'opd.dinkes@spbe.test', 'password' => 'password'])->assertCookieMissing(Devices::COOKIE);
        $this->post('/logout');
        $token = $this->loginApp();
        $device = UserDevice::sole();
        $this->newSession($token)->get('/beranda')->assertOk();
        $this->newSession(substr($token, 0, -1).'x')->get('/beranda')->assertRedirect('/login');

        // Dikeluarkan dari perangkat lain: sesi yang sedang berjalan ikut berakhir.
        $this->newSession($token)->get('/beranda')->assertOk();
        $device->delete();
        $this->get('/beranda')->assertRedirect('/login');
        $this->newSession($token)->get('/beranda')->assertRedirect('/login');
    }

    public function test_sandi_diganti_atau_akun_mati_mengeluarkan_semua_perangkat(): void
    {
        $u = User::where('email', 'opd.dinkes@spbe.test')->firstOrFail();
        [$d] = Devices::create($u, 'HP lama');
        PushSubscription::create(['user_id' => $u->id, 'user_device_id' => $d->id, 'platform' => 'android', 'endpoint' => 't', 'endpoint_hash' => 't']);
        $u->update(['password' => 'sandi-baru-1']);
        $this->assertSame(0, UserDevice::count() + PushSubscription::count());
        Devices::create($u, 'HP');
        $u->update(['is_active' => false]);
        $this->assertSame(0, UserDevice::count());
    }

    public function test_pengguna_lain_tidak_bisa_mengeluarkan_perangkat_orang(): void
    {
        $u = User::where('email', 'opd.dinkes@spbe.test')->firstOrFail();
        [$d] = Devices::create($u, 'HP');
        $this->as('opd.bkd@spbe.test');
        $this->delete("/akun/perangkat/{$d->id}")->assertNotFound();
        $this->post("/admin/pengguna/{$u->id}/keluarkan")->assertForbidden();
        $this->as('superadmin@spbe.test');
        $this->post("/admin/pengguna/{$u->id}/keluarkan")->assertRedirect();
        $this->assertSame(0, UserDevice::count());
    }

    public function test_lama_tidak_aktif_aksi_penting_meminta_sandi(): void
    {
        $token = $this->loginApp('verifikasi@spbe.test');
        $r = $this->submitAs('SUB');
        $stage = $this->ver($r);
        $this->travel(13)->hours();
        $this->newSession($token)->get('/beranda')->assertOk();
        // Tindakan ringan tetap jalan; membaca juga.
        $this->post("/tahap/{$stage->id}/accept")->assertSessionDoesntHaveErrors('butuh_sandi');
        $this->post("/tahap/{$stage->id}/complete")->assertSessionHasErrors('butuh_sandi');
        $this->post('/akun/konfirmasi-sandi', ['password' => 'salah'])->assertSessionHasErrors('password');
        $this->post("/tahap/{$stage->id}/complete")->assertSessionHasErrors('butuh_sandi');
        $this->post('/akun/konfirmasi-sandi', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertFalse(UserDevice::sole()->needs_password);
        $this->post("/tahap/{$stage->id}/complete")->assertSessionDoesntHaveErrors('butuh_sandi');
    }

    /** Ajukan sebagai OPD tanpa mengganggu sesi login yang sedang diuji. */
    private function submitAs(string $code)
    {
        $r = $this->submit($code);
        $this->app['auth']->forgetGuards();

        return $r;
    }

    public function test_tautan_aplikasi_pembungkus(): void
    {
        $this->get('/.well-known/assetlinks.json')->assertNotFound();
        config(['portal.android_package' => 'id.go.contoh', 'portal.android_fingerprints' => 'AA:BB, CC:DD', 'portal.ios_app_id' => 'TIM.id.go.contoh']);
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.sha256_cert_fingerprints', ['AA:BB', 'CC:DD']);
        $this->get('/.well-known/apple-app-site-association')->assertOk()->assertJsonPath('applinks.details.0.appIDs.0', 'TIM.id.go.contoh');
    }

    public function test_aplikasi_pembungkus_menerima_lewat_fcm(): void
    {
        $conf = ['private_key_bits' => 2048, 'config' => base_path('config/php/openssl.cnf')];
        openssl_pkey_export(openssl_pkey_new($conf), $pem, null, $conf);
        $file = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($file, json_encode(['project_id' => 'p1', 'client_email' => 'a@p1', 'private_key' => $pem]));
        config(['portal.fcm_credentials' => $file]);
        $u = $this->as('opd.dinkes@spbe.test');
        $this->postJson('/akun/push', ['platform' => 'android', 'endpoint' => 'token-hp'])->assertOk();
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'fcm.googleapis.com/*' => Http::sequence()->push(['name' => 'x'])->push([], 404)]);
        $u->notify(new PortalNotification('Judul lengkap', 'Isi lengkap', '/beranda', 'info', 'Hasil akhir tersedia', 'SPBE-1 · Subdomain'));
        Http::assertSent(fn ($q) => str_ends_with($q->url(), '/projects/p1/messages:send') && $q['message']['token'] === 'token-hp' && $q['message']['notification'] === ['title' => 'Hasil akhir tersedia', 'body' => 'SPBE-1 · Subdomain']);
        $u->notify(new PortalNotification('a', 'b'));
        $this->assertSame(0, PushSubscription::count());
        unlink($file);
    }
}
