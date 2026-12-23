<?php

namespace Tests\Feature;

use App\Models\FeatureSwitch;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Uji dukungan PWA (manifest dinamis, ikon, sw.js, offline.html) dan optimasi cache/kueri beranda. */
class PwaAndOptimizationTest extends TestCase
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

    public function test_manifest_pwa_dinamis_mengikuti_identitas_portal(): void
    {
        $res = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $res->headers->get('Content-Type'));
        $res->assertJsonFragment([
            'id' => '/',
            'name' => config('portal.branding.name'),
            'start_url' => '/?sumber=pwa',
            'display' => 'standalone',
            'theme_color' => '#13213F',
        ]);
        $this->assertArrayNotHasKey('orientation', $res->json());

        // Setelah superadmin mengubah nama portal, manifest langsung ikut berubah (cache ter-invalidate).
        Branding::saveTexts(['name' => 'Portal SPBE Uji']);
        $this->get('/manifest.webmanifest')->assertOk()->assertJsonFragment(['name' => 'Portal SPBE Uji']);
    }

    public function test_berkas_statis_pwa_tersedia(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
        $this->assertFileExists(public_path('icons/icon-maskable-512.png'));
    }

    public function test_sakelar_fitur_dan_branding_dibaca_dari_cache(): void
    {
        FeatureSwitch::activeKeys();
        Branding::data();

        DB::enableQueryLog();
        DB::flushQueryLog();
        FeatureSwitch::activeKeys();
        Branding::data();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_beranda_opd_dan_internal_berjalan_normal_setelah_optimasi(): void
    {
        $opd = User::where('email', 'opd.bkd@spbe.test')->firstOrFail();
        $this->actingAs($opd)->get('/beranda')->assertOk();

        $pimpinan = User::where('email', 'pimpinan@spbe.test')->firstOrFail();
        $this->actingAs($pimpinan)->get('/beranda')->assertOk();
    }
}
