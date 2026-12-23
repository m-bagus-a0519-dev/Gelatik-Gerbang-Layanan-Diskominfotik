<?php

namespace Tests\Feature;

use App\Models\Service;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Teks hero halaman depan: diubah admin di menu Layanan unggulan, kosong = bawaan. */
class HeroTextTest extends WorkflowTestCase
{
    private function payload(array $hero): array
    {
        return ['show_desktop' => true, 'show_mobile' => true, 'fallback' => 'popular', 'services' => [
            ['id' => Service::value('id'), 'featured' => false, 'featured_order' => 1, 'is_fast' => false],
        ], 'hero' => $hero];
    }

    public function test_admin_mengubah_teks_hero_dan_kosong_kembali_ke_bawaan(): void
    {
        $admin = $this->as('adminweb@spbe.test');
        $this->actingAs($admin)->put('/penyusun/unggulan', $this->payload(['title' => 'Judul uji']))->assertSessionHasNoErrors();
        $this->get('/penyusun/unggulan')->assertInertia(fn (Assert $p) => $p->where('hero.title', 'Judul uji'));

        $this->put('/penyusun/unggulan', $this->payload(['title' => '']))->assertSessionHasNoErrors();
        $this->get('/penyusun/unggulan')->assertInertia(fn (Assert $p) => $p->where('hero.title', config('portal.hero.title')));
    }

    public function test_opd_ditolak_dan_teks_terlalu_panjang_ditolak(): void
    {
        $this->as('opd.bkd@spbe.test'); $this->put('/penyusun/unggulan', $this->payload(['title' => 'X']))->assertForbidden();
        $this->as('adminweb@spbe.test'); $this->put('/penyusun/unggulan', $this->payload(['title' => str_repeat('a', 61)]))
            ->assertSessionHasErrors('hero.title');
    }
}
