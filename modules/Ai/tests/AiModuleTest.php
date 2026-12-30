<?php

namespace Modules\Ai\Tests;

use App\Models\Opd;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Modules\Slots;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\Flow\LegacyFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ai\Support\AiGuide;
use Tests\TestCase;

/** Uji modul M1 (modules/Ai): isolasi saat sakelar mati, panduan dinamis saat nyala, dan batas privasi data. */
class AiModuleTest extends TestCase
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

    private function u(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_saat_sakelar_mati_rute_404_dan_slot_kosong(): void
    {
        $admin = $this->u('adminweb@spbe.test');
        $this->actingAs($admin)->get('/penyusun/panduan-ai')->assertNotFound();
        $this->actingAs($admin)->get('/penyusun/1/versi/1/panduan-ai')->assertNotFound();
        $this->assertSame([], Slots::resolve('services.index.actions', ['user' => $admin, 'path' => 'penyusun']));
    }

    public function test_saat_sakelar_aktif_panduan_mengikuti_data_terkini_dan_bebas_data_sensitif(): void
    {
        $this->switchOn('modul_ai');
        $admin = $this->u('adminweb@spbe.test');
        $team = Team::where('code', 'PSE')->firstOrFail();
        Package::create(['team_id' => $team->id, 'code' => 'pse-perubahan', 'name' => 'Perubahan data PSE', 'is_active' => true]);

        $res = $this->actingAs($admin)->get('/penyusun/panduan-ai')->assertOk();
        $md = $res->streamedContent();
        $this->assertStringContainsString('`KIUF-FUNGSI`', $md);
        $this->assertStringContainsString('`pse-perubahan` — Perubahan data PSE', $md);
        $this->assertStringContainsString('"format": "portal-spbe/layanan-dinas"', $md);

        // Tidak boleh memuat data permohonan, nama OPD, atau email pengguna.
        foreach (ServiceRequest::all() as $r) {
            $this->assertStringNotContainsString($r->ticket_no, $md);
            $this->assertStringNotContainsString($r->title, $md);
        }
        foreach (Opd::pluck('name') as $name) {
            $this->assertStringNotContainsString($name, $md);
        }
        foreach (User::pluck('email') as $email) {
            $this->assertStringNotContainsString($email, $md);
        }

        // Versi tertentu menyertakan draf & slot builder.toolbar aktif.
        $svc = Service::with('versions')->firstOrFail();
        $ver = $svc->versions->first();
        $verMd = $this->actingAs($admin)->get("/penyusun/{$svc->id}/versi/{$ver->id}/panduan-ai")->assertOk()->streamedContent();
        $this->assertStringContainsString('Draf yang sedang disusun', $verMd);

        $slots = Slots::resolve('builder.toolbar', ['user' => $admin, 'params' => ['service' => $svc, 'version' => $ver]]);
        $this->assertCount(1, $slots);
        $this->assertSame('modul::ai/GuideButton', $slots[0]['component']);
    }

    public function test_hak_akses_hanya_admin_web_dan_superadmin(): void
    {
        $this->switchOn('modul_ai');
        $this->actingAs($this->u('opd.bkd@spbe.test'))->get('/penyusun/panduan-ai')->assertForbidden();
        $this->actingAs($this->u('ids@spbe.test'))->get('/penyusun/panduan-ai')->assertForbidden();
        $this->actingAs($this->u('superadmin@spbe.test'))->get('/penyusun/panduan-ai')->assertOk();
    }

    /** Contoh di panduan harus lolos aturan penyusun yang berlaku (docs/28 R2, R8). */
    public function test_contoh_panduan_bisa_diimpor_dan_tanpa_langkah_opsional(): void
    {
        $guide = AiGuide::markdown();
        preg_match('/```json\n(.+?)\n```/s', $guide, $m);
        $def = json_decode($m[1], true);
        $this->assertStringNotContainsString('"optional"', $m[1]);
        $flow = LegacyFlow::convert($def);
        $this->assertSame([], DefinitionValidator::errors(FlowTranslator::run($flow)['issues']));
    }
}
