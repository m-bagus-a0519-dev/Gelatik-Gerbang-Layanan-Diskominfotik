<?php

namespace Modules\Tema\Tests;

use App\Support\Theme;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Modul Tema (docs/08 M2). */
class TemaModuleTest extends WorkflowTestCase
{
    private const GREEN = ['utama' => '#123B2C', 'aksen' => '#F0C04A', 'sudut' => 'tegas'];

    public function test_mati_tidak_ada_halaman_dan_tampilan_bawaan(): void
    {
        $this->withoutVite();
        Theme::save(self::GREEN);
        $this->as('superadmin@spbe.test');
        $this->get('/admin/tema')->assertNotFound();
        $this->get('/beranda')->assertDontSee('--color-brand-900');
        $this->switchOn('modul_tema');
        $this->get('/beranda')->assertSee('--color-brand-900:#123B2C', false)->assertSee('--radius-lg:0.2rem', false);
        $this->getJson('/manifest.webmanifest')->assertJsonPath('theme_color', '#123B2C');
    }

    public function test_hak_validasi_dan_peringatan(): void
    {
        $this->withoutVite();
        $this->switchOn('modul_tema');
        $this->as('adminweb@spbe.test');
        $this->put('/admin/tema', self::GREEN)->assertForbidden();
        $this->as('superadmin@spbe.test');
        $this->put('/admin/tema', ['utama' => 'red;}body{display:none'] + self::GREEN)->assertSessionHasErrors('utama');
        $this->put('/admin/tema', self::GREEN)->assertSessionHasNoErrors();
        $this->assertSame(self::GREEN, Theme::current());
        $this->getJson('/admin/tema/pratinjau?'.http_build_query(self::GREEN))->assertOk()->assertJsonPath('peringatan', []);
        $this->getJson('/admin/tema/pratinjau?'.http_build_query(['utama' => '#FFE680'] + self::GREEN))->assertJsonCount(2, 'peringatan');
        // Bawaan tidak menyimpan apa pun.
        $this->put('/admin/tema', Theme::DEFAULTS);
        $this->assertSame('', Theme::css());
    }
}
