<?php

namespace Modules\Api\Tests;

use App\Integration\ApiKeys;
use App\Integration\Intakes;
use App\Models\ApiCall;
use App\Models\ApiKey;
use App\Models\CardInstance;
use App\Models\Inquiry;
use App\Models\Intake;
use App\Models\Opd;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Api\Models\Webhook;
use Modules\Api\Support\Webhooks;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Akses API Layanan: tingkat izin, jalur bot, titipan, dan webhook (docs/21 §9, docs/20 §8). */
class ApiModuleTest extends WorkflowTestCase
{
    private Opd $opd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutDefer();
        Http::preventStrayRequests();
        $this->switchOn('modul_api');
        Service::where('code', 'SUB')->update(['bot_mode' => 'full']);
        Service::where('code', 'PSE')->update(['bot_mode' => 'intake']);
        $this->opd = Opd::where('name', 'Dinas Perhubungan')->firstOrFail();
    }

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function key(int $level, array $extra = []): string
    {
        return ApiKeys::issue('layanan', ['name' => "Bot {$level}", 'level' => $level] + $extra)[1];
    }

    private function api(string $key): static
    {
        auth()->logout();

        return $this->withHeaders(['Authorization' => "Bearer {$key}", 'Accept' => 'application/json']);
    }

    private function send(string $key, array $over = []): TestResponse
    {
        $item = PackageItem::where('name', 'Subdomain baru')->firstOrFail();

        return $this->api($key)->post('/api/v1/pengajuan', array_replace([
            'layanan' => 'SUB', 'external_ref' => 'chat-1', 'contact_ref' => 'wa:62812', 'judul' => 'Subdomain terminal',
            'pemohon' => ['nama' => 'Yusuf Maulana', 'opd_id' => $this->opd->id, 'hp' => '081300003344'],
            'isian' => ['s_surat' => ['ringkasan' => 'Jadwal bus']],
            'berkas' => ['s_surat' => ['surat' => UploadedFile::fake()->create('surat.pdf', 10)]],
            'kebutuhan' => [['item_id' => $item->id, 'langkah' => 'dns', 'isian' => ['subdomain' => 'terminal']]],
        ], $over));
    }

    public function test_modul_mati_404_dan_kunci_bermasalah_ditolak(): void
    {
        $this->api($this->key(6))->getJson('/api/v1/layanan')->assertOk();
        foreach (['suspended_at' => now(), 'revoked_at' => now(), 'expires_at' => now()->subMinute()] as $col => $v) {
            $this->api($this->key(6, [$col => $v]))->getJson('/api/v1/layanan')->assertUnauthorized();
        }
        $this->api('spbe_live_salah')->getJson('/api/v1/layanan')->assertUnauthorized();
        $this->api(ApiKeys::issue('agen', ['name' => 'A', 'user_id' => $this->u('superadmin')->id])[1])->getJson('/api/v1/layanan')->assertUnauthorized();
        $few = $this->key(1, ['rate_per_minute' => 2]);
        $this->api($few)->getJson('/api/v1/opd')->assertOk();
        $this->getJson('/api/v1/opd')->assertOk();
        $this->getJson('/api/v1/opd')->assertStatus(429);
        \App\Models\FeatureSwitch::where('key', 'modul_api')->first()->update(['status' => 'inactive']);
        $this->api($this->key(6))->getJson('/api/v1/layanan')->assertNotFound();
    }

    public function test_layanan_yang_terlihat_mengikuti_mode_bot_dan_batas_kunci(): void
    {
        $codes = fn (string $k) => collect($this->api($k)->getJson('/api/v1/layanan')->json('data'))->pluck('kode')->sort()->values()->all();
        $this->assertSame(['PSE', 'SUB'], $codes($this->key(1)));
        $this->assertSame(['SUB'], $codes($this->key(1, ['service_ids' => [Service::where('code', 'SUB')->value('id')]])));
        $this->assertSame([], $codes($this->key(1, ['service_ids' => []])));
        config(['app.debug' => true]);
        $this->api($this->key(1))->getJson('/api/v1/layanan/APP')->assertNotFound()->assertJsonMissingPath('trace')->assertJsonMissingPath('file');
        $d = $this->getJson('/api/v1/layanan/SUB')->assertOk()->assertJsonPath('data.kartu.0.id', 's_surat')->json();
        $this->assertStringNotContainsString('verify_hint', json_encode($d));
        $tpl = collect($d['data']['kartu'][0]['isian'])->pluck('templat.url')->filter()->first();
        $this->assertNotNull($tpl);
        $t = \App\Models\DocumentTemplate::findOrFail((int) basename($tpl));
        Storage::put($t->path, 'isi'); // disk palsu dikosongkan antartes
        $this->get(parse_url($tpl, PHP_URL_PATH))->assertOk();
        $this->getJson('/api/v1/layanan/SUB/templat/99999')->assertNotFound();
    }

    public function test_tiap_tingkat_ditolak_di_atas_izinnya(): void
    {
        $r = ServiceRequest::whereHas('service', fn ($q) => $q->where('code', 'SUB'))->firstOrFail();
        $paths = [1 => '/api/v1/opd', 3 => '/api/v1/pengajuan/X?contact_ref=a', 4 => '/api/v1/permohonan', 5 => "/api/v1/permohonan/{$r->id}", 6 => "/api/v1/permohonan/{$r->id}/hasil"];
        foreach (range(1, 6) as $level) {
            $k = $this->key($level);
            foreach ($paths as $need => $path) {
                $status = $this->api($k)->getJson($path)->status();
                $need > $level ? $this->assertSame(403, $status, "tingkat {$level} ke {$path}") : $this->assertNotSame(403, $status, "tingkat {$level} ke {$path}");
            }
        }
        $this->send($this->key(1))->assertForbidden();
        $this->assertSame(1, ApiCall::where('action', 'POST api/v1/pengajuan')->where('status', 403)->count());
    }

    public function test_lampiran_resmi_tim_terbaca_di_hasil_dan_kiriman_internal_tidak(): void
    {
        $r = ServiceRequest::whereHas('service', fn ($q) => $q->where('code', 'SUB'))->firstOrFail();
        $stage = $r->stages()->where('type', 'team')->firstOrFail();
        $x = \App\Models\Result::create(['service_request_id' => $r->id, 'phase_key' => $stage->phase_key, 'title' => 'Hasil', 'sent_by' => 0]);
        $buat = function (string $nama, bool $resmi) use ($r, $stage, $x) {
            Storage::put("uji/{$nama}", 'isi');

            return \App\Models\StageOutput::create(['service_request_id' => $r->id, 'request_stage_id' => $stage->id, 'output_key' => $nama, 'label' => $nama,
                'official' => $resmi, 'path' => "uji/{$nama}", 'original_name' => $nama, 'uploaded_by' => $this->u('infra')->id, 'result_id' => $resmi ? $x->id : null]);
        };
        [$resmi, $internal] = [$buat('resmi.pdf', true), $buat('internal.pdf', false)];
        $url = "/api/v1/permohonan/{$r->id}/hasil";

        $hasil = collect($this->api($this->key(6))->getJson($url)->assertOk()->json('data'))->firstWhere('id', $x->id);
        $this->assertSame([null, ['resmi.pdf']], [$hasil['berkas'], array_column($hasil['lampiran'], 'berkas')]);
        $this->get("{$url}/{$x->id}/lampiran/{$resmi->id}")->assertOk();
        $this->getJson("{$url}/{$x->id}/lampiran/{$internal->id}")->assertNotFound();
        $this->getJson("{$url}/99999/lampiran/{$resmi->id}")->assertNotFound();
        $this->api($this->key(5))->getJson("{$url}/{$x->id}/lampiran/{$resmi->id}")->assertForbidden();
    }

    public function test_layanan_penuh_menjadi_permohonan_dan_kiriman_ulang_tidak_ganda(): void
    {
        $k = $this->key(3);
        $a = $this->send($k)->assertCreated()->json('data');
        $this->assertStringStartsWith('KOMINFOTIK-', $a['tiket']);
        $this->assertStringContainsString('/status/', $a['tautan']);
        $b = $this->send($k)->assertOk()->json('data');
        $this->assertSame($a['tiket'], $b['tiket']);
        $this->assertSame(1, ServiceRequest::where('channel', 'bot')->count());
        $r = ServiceRequest::where('ticket_no', $a['tiket'])->firstOrFail();
        $this->assertNull($r->user_id);
        $this->assertSame('verifikasi', $r->status);
        $this->assertSame(1, $r->items()->count());
        $this->assertTrue($this->u('verifikasi')->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], $a['tiket'])));
        // Kunci lain dengan external_ref sama adalah kiriman lain.
        $this->send($this->key(2))->assertCreated();
        $this->assertSame(2, ServiceRequest::where('channel', 'bot')->count());
    }

    public function test_judul_boleh_kosong_bila_ada_pertanyaan_judul(): void
    {
        $s = Service::where('code', 'SUB')->firstOrFail();
        $def = $s->activeVersion->definition;
        $def['phases'][0]['service_cards'][0]['components'][] = ['key' => 'nama', 'type' => 'text', 'label' => 'Nama kegiatan', 'required' => true, 'as_title' => true];
        $s->activeVersion->update(['definition' => $def]);
        $k = $this->key(3);
        $this->assertFalse($this->api($k)->getJson('/api/v1/layanan/SUB')->assertOk()->json('data.judul_wajib'));
        $this->send($k, ['judul' => null])->assertStatus(422)->assertJsonValidationErrors('isian.s_surat.nama');
        $this->send($k, ['judul' => null, 'isian' => ['s_surat' => ['ringkasan' => 'Jadwal bus', 'nama' => 'Terminal terpadu']]])->assertCreated();
        $this->assertSame('Terminal terpadu', ServiceRequest::where('channel', 'bot')->latest('id')->value('title'));
    }

    public function test_isian_diperiksa_seperti_formulir_web(): void
    {
        $k = $this->key(3);
        $this->send($k, ['berkas' => []])->assertStatus(422)->assertJsonValidationErrors('isian.s_surat.surat');
        $this->send($k, ['berkas' => ['s_surat' => ['surat' => UploadedFile::fake()->create('virus.exe', 5)]]])->assertStatus(422);
        $this->send($k, ['judul' => null])->assertJsonValidationErrors('judul');
        $this->send($k, ['pemohon' => ['nama' => 'X', 'opd_id' => $this->opd->id]])->assertJsonValidationErrors('pemohon.email');
        $this->send($k, ['layanan' => 'APP'])->assertJsonValidationErrors('layanan');
        $this->send($k, ['kebutuhan' => [['item_id' => 999, 'langkah' => 'dns']]])->assertJsonValidationErrors('kebutuhan.0');
        $this->assertSame(0, ServiceRequest::where('channel', 'bot')->count());
    }

    public function test_status_dan_jawaban_hanya_untuk_kontak_yang_sama(): void
    {
        $k = $this->key(3);
        $t = $this->send($k)->json('data.tiket');
        $this->getJson("/api/v1/pengajuan/{$t}")->assertStatus(422);
        $this->getJson("/api/v1/pengajuan/{$t}?contact_ref=wa:lain")->assertNotFound();
        $this->api($this->key(3))->getJson("/api/v1/pengajuan/{$t}?contact_ref=wa:62812")->assertNotFound();

        $r = ServiceRequest::where('ticket_no', $t)->firstOrFail();
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($r->stages()->where('type', 'verification')->first(), 'Surat belum distempel');
        $card = $this->api($k)->getJson("/api/v1/pengajuan/{$t}?contact_ref=wa:62812")->assertOk()->json('data.perlu_jawaban.0');
        $this->assertStringContainsString('distempel', $card['pesan']);
        $body = ['kartu_id' => $card['kartu_id'], 'isian' => ['catatan' => '']];
        $this->postJson("/api/v1/pengajuan/{$t}/jawaban", $body + ['contact_ref' => 'wa:lain'])->assertNotFound();
        $this->postJson("/api/v1/pengajuan/{$t}/jawaban", $body + ['contact_ref' => 'wa:62812'])->assertStatus(422);
        $ci = CardInstance::find($card['kartu_id']);
        [$vals, $files] = $this->answers($ci);
        $this->post("/api/v1/pengajuan/{$t}/jawaban", ['contact_ref' => 'wa:62812', 'kartu_id' => $ci->id, 'isian' => $vals, 'berkas' => $files])->assertOk()->assertJsonPath('data.perlu_jawaban', []);
        $this->assertSame('responded', $ci->fresh()->status);
        $this->assertStringContainsString('lewat Bot 3', $r->activities()->where('action', 'card_responded')->first()->description);
    }

    public function test_layanan_butuh_akun_menjadi_titipan_sampai_dikirim_pemilik_akun(): void
    {
        $k = $this->key(3);
        $file = UploadedFile::fake()->create('surat-titip.pdf', 12);
        $pse = $this->api($k)->getJson('/api/v1/layanan/PSE')->json('data');
        $card = collect($pse['kartu'])->first(fn ($c) => collect($c['isian'])->contains('jenis', 'upload'));
        $upload = collect($card['isian'])->firstWhere('jenis', 'upload')['kunci'];
        $before = ServiceRequest::count();
        $d = $this->send($k, ['layanan' => 'PSE', 'judul' => null, 'isian' => [], 'kebutuhan' => [], 'berkas' => [$card['id'] => [$upload => $file]]])->assertCreated()->json('data');
        $this->assertStringStartsWith('TB-', $d['tiket']);
        $this->assertTrue($d['perlu_login']);
        $this->assertSame($before, ServiceRequest::count());
        $i = Intake::where('ticket_no', $d['tiket'])->firstOrFail();

        $this->flushHeaders(); // kembali ke peramban biasa
        // Hanya yang berhak menangani.
        foreach (['pse', 'opd.bkd', 'pimpinan'] as $who) {
            $this->actingAs($this->u($who))->get('/titipan')->assertForbidden();
            $this->put("/titipan/{$i->id}", ['status' => 'dihubungi'])->assertForbidden();
            $this->post("/titipan/{$i->id}/tautkan", ['user_id' => 1])->assertForbidden();
            $this->get("/titipan/{$i->id}/berkas/0")->assertForbidden();
        }
        $owner = User::create(['name' => 'Yusuf', 'email' => 'yusuf@spbe.test', 'role' => 'opd', 'opd_id' => $this->opd->id, 'password' => 'password', 'email_verified_at' => now()])->fresh();
        $this->actingAs($owner)->get("/layanan/PSE/ajukan?titipan={$i->id}")->assertInertia(fn ($p) => $p->where('intake', null));

        $this->actingAs($this->u('verifikasi'))->get("/titipan?id={$i->id}")->assertOk()->assertInertia(fn ($p) => $p->where('picked.ticket', $i->ticket_no)->has('picked.files', 1)->has('picked.candidates', 1));
        $this->get("/titipan/{$i->id}/berkas/0")->assertOk();
        $this->put("/titipan/{$i->id}", ['status' => 'dihubungi'])->assertSessionHasNoErrors();
        $this->post("/titipan/{$i->id}/tautkan", ['user_id' => $this->u('pse')->id])->assertSessionHasErrors('user_id');
        $this->post("/titipan/{$i->id}/tautkan", ['user_id' => $owner->id])->assertSessionHasNoErrors();
        $this->post("/titipan/{$i->id}/tautkan", ['user_id' => $owner->id])->assertSessionHasErrors('status');

        $this->actingAs($owner)->get("/layanan/PSE/ajukan?titipan={$i->id}")->assertInertia(fn ($p) => $p->where("intake.files.{$card['id']}.{$upload}.name", 'surat-titip.pdf'));
        // Pengguna lain tidak bisa memakai titipan itu.
        $this->actingAs($this->u('opd.bkd'))->post('/layanan/PSE/ajukan', ['title' => 'Curi', 'intake_id' => $i->id, 'kept' => [$card['id'] => [$upload => ['name' => 'x']]]])->assertSessionHasErrors();

        $vals = [];
        foreach ($pse['kartu'] as $c) {
            foreach ($c['isian'] as $f) {
                if ($f['jenis'] !== 'upload') {
                    $vals[$c['id']][$f['kunci']] = $this->sampleValue(['type' => $f['jenis'], 'options' => $f['pilihan'] ?? [], 'columns' => []], 'isi');
                }
            }
        }
        $other = [];
        foreach ($pse['kartu'] as $c) {
            foreach ($c['isian'] as $f) {
                if ($f['jenis'] === 'upload' && ! ($c['id'] === $card['id'] && $f['kunci'] === $upload)) {
                    $other[$c['id']][$f['kunci']] = UploadedFile::fake()->create('b.pdf', 3);
                }
            }
        }
        $this->actingAs($owner)->post('/layanan/PSE/ajukan', ['title' => 'PSE dari titipan', 'intake_id' => $i->id, 'kept' => [$card['id'] => [$upload => ['name' => 'x']]], 'cards' => $vals, 'files' => $other])->assertSessionHasNoErrors();
        $r = ServiceRequest::where('title', 'PSE dari titipan')->firstOrFail();
        $this->assertTrue($r->attachments()->where('original_name', 'surat-titip.pdf')->exists());
        $this->assertSame([$r->id, 'wa:62812'], [$i->fresh()->service_request_id, $r->contact_ref]);
        $this->assertNull($r->link()->first());
        // Nomor titipan lama tetap bisa ditanyakan bot; pemohon diarahkan login, tanpa rincian.
        $s = $this->api($k)->getJson("/api/v1/pengajuan/{$i->ticket_no}?contact_ref=wa:62812")->assertOk()->json('data');
        $this->assertSame($r->ticket_no, $s['tiket']);
        $this->assertTrue($s['perlu_login']);
        $this->assertArrayNotHasKey('langkah', $s);
    }

    public function test_titipan_lama_diingatkan_sekali_dan_tidak_dihapus(): void
    {
        $this->send($this->key(2), ['layanan' => 'PSE', 'judul' => null, 'isian' => [], 'kebutuhan' => [], 'berkas' => []])->assertCreated();
        $this->assertSame(0, Intakes::remind());
        Intake::query()->update(['created_at' => now()->subDays(31)]);
        $this->assertSame(1, Intakes::remind());
        $this->assertSame(0, Intakes::remind());
        $this->assertSame(1, Intake::count());
    }

    public function test_membaca_isi_menurut_tingkat_dan_rahasia_tetap_tertutup(): void
    {
        $r = $this->submit('SUB', 'opd.bkd@spbe.test');
        Inquiry::create(['service_request_id' => $r->id, 'from_user_id' => $this->u('pimpinan')->id, 'kind' => 'teguran', 'message' => 'ISI-TEGURAN']);
        \App\Models\Activity::log($r, 'x', 'CATATAN-INTERNAL', true);
        $card = CardInstance::where('service_request_id', $r->id)->where('purpose', 'service')->firstOrFail();
        $card->update(['components' => [...$card->components, ['key' => 'sandi', 'type' => 'text', 'label' => 'Sandi', 'secret' => true, 'recipients' => [$r->stages()->where('type', 'team')->first()->team->code]]], 'responses' => $card->responses + ['sandi' => 'NILAI-RAHASIA']]);

        $list = $this->api($this->key(4))->getJson('/api/v1/permohonan')->assertOk();
        $this->assertTrue(collect($list->json('data'))->contains('tiket', $r->ticket_no), 'Permohonan berakun ikut terbaca.');
        $this->assertStringNotContainsString('jawab', $list->getContent());
        $five = $this->api($this->key(5))->getJson("/api/v1/permohonan/{$r->id}")->assertOk()->getContent();
        $six = $this->api($this->key(6))->getJson("/api/v1/permohonan/{$r->id}")->assertOk()->getContent();
        $this->assertStringContainsString('opd.bkd@spbe.test', $five);
        $this->assertStringNotContainsString('NILAI-RAHASIA', $five);
        $this->assertStringContainsString('NILAI-RAHASIA', $six);
        foreach ([$five, $six] as $body) {
            $this->assertStringNotContainsString('ISI-TEGURAN', $body);
            $this->assertStringNotContainsString('CATATAN-INTERNAL', $body);
            foreach (User::where('role', '!=', 'opd')->pluck('name') as $n) {
                $this->assertStringNotContainsString($n, $body);
            }
        }
        $r->stages()->update(['status' => 'done']);
        $this->assertStringNotContainsString('NILAI-RAHASIA', $this->getJson("/api/v1/permohonan/{$r->id}")->getContent());

        $a = $r->attachments()->firstOrFail();
        $this->get("/api/v1/permohonan/{$r->id}/berkas/{$a->id}")->assertOk();
        // Layanan "butuh akun" tidak terbaca di tingkat mana pun, begitu juga berkas permohonan lain.
        $pse = $this->submit('PSE');
        $this->api($this->key(6))->getJson("/api/v1/permohonan/{$pse->id}")->assertNotFound();
        $this->get("/api/v1/permohonan/{$r->id}/berkas/".($pse->attachments()->value('id') ?? 0))->assertNotFound();
        Service::where('code', 'SUB')->update(['bot_mode' => 'none']);
        $this->getJson("/api/v1/permohonan/{$r->id}")->assertNotFound();
    }

    public function test_webhook_ditandatangani_tanpa_isian_dan_berakun_diajak_login(): void
    {
        Http::fake(['bot.test/*' => Http::response('ok')]);
        $k = $this->key(3, ['webhook_url' => 'https://bot.test/kabar', 'webhook_secret' => 'rahasia-webhook']);
        $t = $this->send($k)->json('data.tiket');
        $r = ServiceRequest::where('ticket_no', $t)->firstOrFail();
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($r->stages()->where('type', 'verification')->first(), 'Kurang stempel');
        Webhooks::flush();
        Http::assertSent(function ($q) use ($t) {
            $sig = 'sha256='.hash_hmac('sha256', $q->header('X-Portal-Timestamp')[0].'.'.$q->body(), 'rahasia-webhook');

            return $q->header('X-Portal-Signature')[0] === $sig && $q['kejadian'] === 'perlu_perbaikan' && $q['tiket'] === $t && $q['contact_ref'] === 'wa:62812'
                && str_contains($q['pesan'], 'Kurang stempel') && str_contains($q['tautan'], '/status/') && ! str_contains($q->body(), 'Jadwal bus') && ! str_contains($q->body(), 'surat.pdf');
        });
        $this->assertSame(0, Webhook::whereNull('delivered_at')->count());

        // Permohonan berakun dari titipan: tanpa catatan tim, hanya ajakan login.
        $acc = $this->submit('SUB');
        $acc->update(['api_key_id' => ApiKey::latest('id')->value('id'), 'contact_ref' => 'wa:9']);
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($acc->stages()->where('type', 'verification')->first(), 'CATATAN-SENSITIF');
        $w = Webhook::latest('id')->first();
        $this->assertTrue($w->payload['perlu_login']);
        $this->assertStringNotContainsString('CATATAN-SENSITIF', json_encode($w->payload));
    }

    public function test_webhook_gagal_dicoba_ulang_lalu_tim_verifikasi_dikabari(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $k = $this->key(3, ['webhook_url' => 'https://bot.test/kabar', 'webhook_secret' => 's']);
        $this->send($k)->assertCreated();
        Webhooks::flush();
        $w = Webhook::firstOrFail();
        $this->assertSame(1, $w->attempts);
        $this->assertStringContainsString('500', ApiKey::latest('id')->first()->webhook_error);
        foreach ([2, 6, 16, 61] as $min) {
            $this->travel($min)->minutes();
            Webhooks::flush();
        }
        $w->refresh();
        $this->assertSame(5, $w->attempts);
        $this->assertNotNull($w->failed_at);
        $this->assertNull($w->next_attempt_at);
        $this->assertTrue($this->u('verifikasi')->notifications()->get()->contains(fn ($n) => $n->data['title'] === 'Kabar ke bot gagal terkirim'));
        Storage::disk()->assertExists(ServiceRequest::where('channel', 'bot')->first()->attachments()->first()->path);
    }

    public function test_halaman_kunci_hanya_untuk_yang_berwenang(): void
    {
        $this->actingAs($this->u('adminweb'))->get('/admin/akses-api')->assertForbidden();
        $this->u('adminweb')->capabilities()->create(['capability' => 'api.kelola', 'granted_by' => 1]);
        $admin = $this->u('adminweb');
        $page = $this->actingAs($admin)->get('/admin/akses-api')->assertOk()->viewData('page')['props'];
        $this->assertStringNotContainsString('key_hash', json_encode($page['keys']));
        $new = fn (array $o) => $this->post('/admin/akses-api', $o + ['module' => 'layanan', 'name' => 'Bot', 'level' => 3, 'rate_per_minute' => 60]);
        $new(['webhook_url' => 'http://bot.test/x'])->assertSessionHasErrors('webhook_url');
        $new(['webhook_url' => 'https://bot.test/x'])->assertSessionHasNoErrors()->assertSessionHas('api_key', fn ($v) => str_starts_with($v['key'], 'spbe_live_') && strlen($v['secret']) === 40);
        $k = ApiKey::latest('id')->first();
        $this->post('/admin/akses-api', ['module' => 'agen', 'name' => 'A', 'rate_per_minute' => 60, 'user_id' => $this->u('superadmin')->id])->assertSessionHasErrors('user_id');
        $this->put("/admin/akses-api/{$k->id}/status", ['state' => 'revoke'])->assertSessionHasNoErrors();
        $this->put("/admin/akses-api/{$k->id}/status", ['state' => 'resume'])->assertStatus(422);
        $this->put('/penyusun/'.Service::where('code', 'APP')->value('id').'/jalur', ['bot_mode' => 'intake'])->assertSessionHasNoErrors();
        $this->put('/penyusun/'.Service::where('code', 'APP')->value('id').'/jalur', ['bot_mode' => 'apa'])->assertSessionHasErrors('bot_mode');
    }
}
