<?php

namespace Modules\Agent\Tests;

use App\Integration\ApiKeys;
use App\Models\Activity;
use App\Models\ApiCall;
use App\Models\ApiKey;
use App\Models\CardInstance;
use App\Models\Inquiry;
use App\Models\Intake;
use App\Models\Opd;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Modules\Agent\Support\Caller;
use Modules\Agent\Support\ModelSettings;
use Modules\Agent\Support\Toolbox;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Akses Agen: hak mengikuti akun, tanpa isi, hanya baca, dan protokol MCP lama serta baru (docs/23 §8). */
class AgentModuleTest extends WorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutDefer();
        Http::preventStrayRequests();
        $this->switchOn('modul_agen', 'modul_api');
    }

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function agent(string $who, array $extra = []): string
    {
        return ApiKeys::issue('agen', ['name' => "Agen {$who}", 'user_id' => $this->u($who)->id] + $extra)[1];
    }

    private function run_(string $who, string $tool, array $args = [], ?ApiKey $key = null): array
    {
        return Toolbox::call(new Caller($this->u($who), $key), $tool, $args);
    }

    private function mcp(string $key, string $method, array $params = [], array $headers = [], mixed $id = 1)
    {
        auth()->logout();
        $this->flushHeaders();

        return $this->postJson('/mcp', array_filter(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], fn ($v) => $v !== null), ['Authorization' => "Bearer {$key}"] + $headers);
    }

    private function modern(string $key, string $method, array $params = [], array $headers = [])
    {
        return $this->mcp($key, $method, $params + ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => []]],
            $headers + ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method] + (isset($params['name']) ? ['Mcp-Name' => $params['name']] : []));
    }

    public function test_modul_mati_akun_nonaktif_dan_kunci_dicabut_ditolak(): void
    {
        $k = $this->agent('pimpinan');
        $this->mcp($k, 'tools/list')->assertOk();
        $this->mcp('salah', 'tools/list')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $this->mcp(ApiKeys::issue('layanan', ['name' => 'x', 'level' => 6])[1], 'tools/list')->assertUnauthorized();
        $this->mcp($k, 'tools/list', [], ['Origin' => 'https://jahat.test'])->assertForbidden();
        $this->u('pimpinan')->update(['is_active' => false]);
        $this->mcp($k, 'tools/list')->assertUnauthorized();
        $this->mcp($this->agent('ketua', ['revoked_at' => now()]), 'tools/list')->assertUnauthorized();
        \App\Models\FeatureSwitch::where('key', 'modul_agen')->first()->update(['status' => 'inactive']);
        $this->mcp($k, 'tools/list')->assertNotFound();
        $this->actingAs($this->u('verifikasi'))->postJson('/asisten', ['alat' => 'perlu_perhatian'])->assertNotFound();
    }

    public function test_protokol_lama_dan_baru(): void
    {
        $k = $this->agent('pimpinan');
        $this->mcp($k, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonMissingPath('result.resultType');
        $this->mcp($k, 'initialize', ['protocolVersion' => '1999-01-01'])->assertJsonPath('result.protocolVersion', '2025-11-25');
        $this->mcp($k, 'notifications/initialized', [], [], null)->assertStatus(202);
        $this->mcp($k, 'ping')->assertOk();
        $this->get('/mcp', ['Authorization' => "Bearer {$k}"])->assertStatus(405);

        $this->modern($k, 'server/discover')->assertOk()->assertJsonPath('result.supportedVersions', ['2026-07-28'])->assertJsonPath('result.resultType', 'complete');
        $this->modern($k, 'tools/list')->assertOk()->assertJsonPath('result.cacheScope', 'private')->assertJsonPath('result.tools.0.annotations.readOnlyHint', true);
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan', 'arguments' => ['kata' => 'subdomain']])->assertOk()->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.layanan.0.kode', 'SUB');
        // Kata dicocokkan satu per satu, urutannya bebas, termasuk kata kunci dari admin website.
        \App\Models\Service::where('code', 'SUB')->update(['keywords' => 'alamat web', 'description' => 'Untuk menandatangani dokumen']);
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan', 'arguments' => ['kata' => 'tanda tangan']])->assertOk()->assertJsonPath('result.structuredContent.layanan.0.kode', 'SUB');
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan', 'arguments' => ['kata' => 'web subdomain']])->assertOk()->assertJsonCount(1, 'result.structuredContent.layanan')->assertJsonPath('result.structuredContent.layanan.0.kode', 'SUB');
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan', 'arguments' => ['kata' => 'subdomain kapal']])->assertOk()->assertJsonCount(0, 'result.structuredContent.layanan');
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan'], ['Mcp-Name' => 'lain'])->assertStatus(400)->assertJsonPath('error.code', -32020);
        $this->modern($k, 'tools/call', ['name' => 'cari_layanan'], ['Mcp-Name' => '=?base64?'.base64_encode('cari_layanan').'?='])->assertOk();
        $this->modern($k, 'tools/list', [], ['MCP-Protocol-Version' => '2025-06-18'])->assertStatus(400)->assertJsonPath('error.code', -32020);
        $this->mcp($k, 'tools/list', [], ['MCP-Protocol-Version' => '2030-01-01'])->assertStatus(400)->assertJsonPath('error.code', -32022);
        $this->modern($k, 'ping')->assertNotFound()->assertJsonPath('error.code', -32601);
        $this->mcp($k, 'tools/call', ['name' => 'hapus_semua'])->assertJsonPath('error.code', -32602);
    }

    public function test_hasil_mengikuti_hak_akun(): void
    {
        foreach (['pimpinan', 'verifikasi', 'koordinator.infra', 'uji.beban', 'opd.dinkes', 'opd.dinkes2'] as $who) {
            $may = ServiceRequest::visibleTo($this->u($who))->pluck('ticket_no')->sort()->values()->all();
            [$d] = $this->run_($who, 'cari_permohonan', ['batas' => 30]);
            $this->assertSame($may, collect($d['permohonan'])->pluck('tiket')->sort()->values()->all(), $who);
            foreach (ServiceRequest::whereNotIn('ticket_no', $may)->pluck('ticket_no') as $t) {
                $this->assertTrue($this->run_($who, 'kondisi_permohonan', ['tiket' => $t])[1], "{$who} seharusnya tidak melihat {$t}");
                $this->assertTrue($this->run_($who, 'buka_halaman', ['tiket' => $t])[1]);
            }
        }
        $this->assertTrue($this->run_('uji.beban', 'buka_halaman', ['halaman' => 'akses-api'])[1]);
        $this->assertFalse($this->run_('superadmin', 'buka_halaman', ['halaman' => 'akses-api'])[1]);
    }

    public function test_hasil_alat_tidak_pernah_memuat_isi(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes@spbe.test');
        $card = CardInstance::where('service_request_id', $r->id)->firstOrFail();
        $card->update(['responses' => ['ringkasan' => 'ISIAN-RAHASIA'], 'message' => 'PESAN-KARTU']);
        Inquiry::create(['service_request_id' => $r->id, 'from_user_id' => $this->u('pimpinan')->id, 'kind' => 'teguran', 'message' => 'ISI-TEGURAN']);
        Activity::log($r, 'x', 'CATATAN-INTERNAL', true);
        $r->update(['contact_email' => 'kontak@rahasia.test', 'contact_phone' => '08KONTAK']);
        $bot = ApiKeys::issue('layanan', ['name' => 'Bot', 'level' => 2])[0];
        Intake::create(['ticket_no' => 'TB-1', 'service_id' => 1, 'opd_id' => Opd::first()->id, 'api_key_id' => $bot->id, 'external_ref' => 'a', 'contact_ref' => 'wa:RAHASIA', 'name' => 'Wulan', 'email' => 'wulan@rahasia.test', 'phone' => '08TITIP', 'responses' => ['x' => ['y' => 'ISIAN-RAHASIA']]]);
        $hidden = ['ISIAN-RAHASIA', 'PESAN-KARTU', 'ISI-TEGURAN', 'CATATAN-INTERNAL', 'rahasia.test', '08KONTAK', '08TITIP', 'wa:RAHASIA', '.pdf', $this->u('opd.dinkes')->email];
        $args = ['jelaskan_layanan' => ['kode' => 'SUB'], 'kondisi_permohonan' => ['tiket' => $r->ticket_no], 'buka_halaman' => ['tiket' => $r->ticket_no]];
        foreach (['superadmin', 'verifikasi', 'opd.dinkes'] as $who) {
            foreach (array_keys(Toolbox::for(new Caller($this->u($who)))) as $tool) {
                [$d, $err] = $this->run_($who, $tool, $args[$tool] ?? []);
                $this->assertFalse($err, "{$who} {$tool}");
                foreach ($hidden as $h) {
                    $this->assertStringNotContainsString($h, json_encode($d, JSON_UNESCAPED_SLASHES), "{$who} {$tool}");
                }
            }
        }
        // Tanda teguran terlihat internal, tidak oleh OPD; nama petugas tidak terlihat OPD.
        $this->assertStringContainsString('teguran', json_encode($this->run_('verifikasi', 'kondisi_permohonan', ['tiket' => $r->ticket_no])[0]));
        $opd = json_encode($this->run_('opd.dinkes', 'cari_permohonan', ['batas' => 30])[0]);
        $this->assertStringNotContainsString('teguran', $opd);
        foreach (User::where('role', '!=', 'opd')->pluck('name') as $n) {
            $this->assertStringNotContainsString($n, $opd);
        }
        $this->assertArrayHasKey('titipan_belum_ditangani', $this->run_('verifikasi', 'perlu_perhatian')[0]);
        $this->assertArrayNotHasKey('titipan_belum_ditangani', $this->run_('uji.beban', 'perlu_perhatian')[0]);
    }

    public function test_membaca_isi_adalah_irisan_hak(): void
    {
        Service::where('code', 'SUB')->update(['bot_mode' => 'full']);
        $dinkes = $this->submit('SUB', 'opd.dinkes@spbe.test');
        $bkd = $this->submit('SUB', 'opd.bkd@spbe.test');
        $pse = $this->submit('PSE', 'opd.dinkes@spbe.test');
        $content = ApiKeys::issue('layanan', ['name' => 'Isi', 'level' => 6])[0];
        $names = fn (string $k) => collect($this->mcp($k, 'tools/list')->json('result.tools'))->pluck('name')->all();
        $this->assertNotContains('baca_permohonan', $names($this->agent('opd.dinkes')));

        $k = $this->agent('opd.dinkes', ['content_key_id' => $content->id]);
        $this->assertContains('baca_permohonan', $names($k));
        $read = fn (ServiceRequest $r) => $this->mcp($k, 'tools/call', ['name' => 'baca_permohonan', 'arguments' => ['tiket' => $r->ticket_no]]);
        $read($dinkes)->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.data_pemohon.tiket', $dinkes->ticket_no);
        $read($bkd)->assertJsonPath('result.isError', true);   // di luar hak akun, walau kuncinya tingkat 6
        $read($pse)->assertJsonPath('result.isError', true);   // layanannya tidak dibuka untuk bot
        $this->assertSame(6, ApiCall::where('action', 'baca_permohonan')->where('service_request_id', $dinkes->id)->first()->level);
        $content->update(['suspended_at' => now()]);
        $this->assertNotContains('baca_permohonan', $names($k));
        $content->update(['suspended_at' => null, 'level' => 4]);
        $this->assertNotContains('baca_permohonan', $names($k));
    }

    public function test_tidak_ada_alat_yang_mengubah_data(): void
    {
        foreach (glob(base_path('modules/Agent/Tools/*.php')) as $f) {
            $code = file_get_contents($f);
            $this->assertDoesNotMatchRegularExpression('/WorkflowEngine;|->(update|save|delete|create|insert|notify|increment)\(|::(create|insert|update|updateOrCreate|dispatch)\(|DB::/', $code, basename($f));
        }
        $n = [ServiceRequest::count(), Activity::count(), ServiceRequest::max('updated_at')];
        foreach (array_keys(Toolbox::for(new Caller($this->u('superadmin')))) as $tool) {
            $this->run_('superadmin', $tool, ['tiket' => ServiceRequest::value('ticket_no'), 'kode' => 'SUB']);
        }
        $this->assertSame($n, [ServiceRequest::count(), Activity::count(), ServiceRequest::max('updated_at')]);
    }

    public function test_asisten_portal_tanpa_dan_dengan_model(): void
    {
        $r = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->firstOrFail();
        $ask = fn (string $who, string $q) => $this->actingAs($this->u($who))->postJson('/asisten', ['pesan' => [['role' => 'user', 'content' => $q]]])->assertOk();
        $ask('opd.dinkes', 'Rujukan')->assertJsonPath('kartu.0.url', "/permohonan/{$r->id}");
        $this->assertCount(0, $ask('opd.bkd', 'Rujukan')->json('kartu'));
        $this->postJson('/asisten', ['alat' => 'baca_permohonan'])->assertStatus(422);

        $this->actingAs($this->u('adminweb'))->put('/admin/asisten', ['url' => 'https://model.test/v1', 'model' => 'm'])->assertForbidden();
        $this->actingAs($this->u('superadmin'))->putJson('/admin/asisten', ['url' => 'http://model.test/v1', 'model' => 'm'])->assertStatus(422);
        $this->put('/admin/asisten', ['url' => 'https://model.test/v1/', 'model' => 'm', 'key' => 'KUNCI-MODEL'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('KUNCI-MODEL', $this->get('/admin/akses-api')->getContent());
        Http::fake(['model.test/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => '1', 'type' => 'function', 'function' => ['name' => 'kondisi_permohonan', 'arguments' => json_encode(['tiket' => $r->ticket_no])]]]]]]])
            ->push(['choices' => [['message' => ['content' => 'Sedang diuji.']]]])
            ->push('', 500)]);
        $ask('opd.dinkes', 'Bagaimana permohonan saya?')->assertJsonPath('teks', 'Sedang diuji.')->assertJsonPath('kartu.0.sub', $r->ticket_no);
        Http::assertSent(fn ($q) => $q->url() === 'https://model.test/v1/chat/completions' && $q->header('Authorization')[0] === 'Bearer KUNCI-MODEL' && ! str_contains($q->body(), $this->u('opd.dinkes')->email));
        // Penyedia bermasalah: asisten tetap menjawab dengan pencarian.
        $this->assertStringContainsString('tidak bisa dihubungi', $ask('opd.dinkes', 'Rujukan')->json('teks'));
        ModelSettings::save(['url' => 'https://lain.test/v1', 'model' => 'm']);
        $this->assertNull(ModelSettings::key(), 'Kunci penyedia lama tidak ikut ke alamat baru.');
    }
}
