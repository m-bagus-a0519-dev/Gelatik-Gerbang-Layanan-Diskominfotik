<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Identitas portal: hanya superadmin yang bisa mengubah; nilai tampil di semua halaman; logo divalidasi dan dilayani publik. */
class BrandingTest extends TestCase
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

    public function test_bawaan_dari_config_dan_tanpa_logo_unggahan(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $p) => $p
            ->where('app.name', config('portal.branding.name'))
            ->where('app.subtitle', config('portal.branding.subtitle'))
            ->where('app.logo', null));
        $this->get('/branding/logo')->assertNotFound();
    }

    public function test_awalan_tiket_diganti_hanya_untuk_tiket_baru(): void
    {
        $lama = \App\Models\ServiceRequest::whereNotNull('ticket_no')->pluck('ticket_no', 'id')->all();
        $this->assertStringStartsWith('KOMINFOTIK-', (new \App\Workflow\TicketNumber)->next());
        $this->actingAs($this->u('superadmin@spbe.test'));
        foreach (['A B', 'X', '1AB', 'TB', 'A-B'] as $salah) {
            $this->post('/admin/identitas', ['ticket_prefix' => $salah])->assertSessionHasErrors('ticket_prefix');
        }
        $this->post('/admin/identitas', ['ticket_prefix' => 'diskominfotik'])->assertSessionHasNoErrors();
        $this->assertSame('DISKOMINFOTIK-'.now()->format('ym').'-0001', (new \App\Workflow\TicketNumber)->next());
        $this->assertSame($lama, \App\Models\ServiceRequest::whereNotNull('ticket_no')->pluck('ticket_no', 'id')->all());
        $this->post('/admin/identitas', ['ticket_prefix' => ''])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('KOMINFOTIK-', (new \App\Workflow\TicketNumber)->next());
        $this->actingAs($this->u('adminweb@spbe.test'))->post('/admin/identitas', ['ticket_prefix' => 'LAIN'])->assertForbidden();
    }

    public function test_superadmin_mengubah_nama_dan_logo_lalu_tampil_di_semua_peran(): void
    {
        $this->actingAs($this->u('superadmin@spbe.test'))->post('/admin/identitas', [
            'name' => 'Portal SPBE Lampung', 'subtitle' => 'Bidang Tata Kelola', 'institution' => 'Diskominfotik Lampung',
            'logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->u('opd.bkd@spbe.test'))->get('/beranda')->assertInertia(fn (Assert $p) => $p
            ->where('app.name', 'Portal SPBE Lampung')
            ->where('app.subtitle', 'Bidang Tata Kelola')
            ->where('app.logo', fn ($url) => str_starts_with($url, '/branding/logo?v=')));
        $this->assertTrue(Activity::where('action', 'branding')->exists());

        auth()->logout();
        $this->get('/branding/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_mengosongkan_kolom_kembali_ke_bawaan_dan_logo_bisa_dikembalikan(): void
    {
        $admin = $this->u('superadmin@spbe.test');
        $this->actingAs($admin)->post('/admin/identitas', ['name' => 'Nama Lain', 'logo' => UploadedFile::fake()->image('a.png', 64, 64)]);
        $this->actingAs($admin)->post('/admin/identitas', ['name' => '', 'remove_logo' => true])->assertSessionHasNoErrors();

        $this->get('/beranda')->assertInertia(fn (Assert $p) => $p->where('app.name', config('portal.branding.name'))->where('app.logo', null));
        $this->assertSame([], Storage::disk('local')->files('branding'));
    }

    public function test_logo_svg_pdf_dan_terlalu_besar_ditolak(): void
    {
        $admin = $this->u('superadmin@spbe.test');
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        foreach ([
            $svg,
            UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('besar.png', 3000, 3000),
            UploadedFile::fake()->image('kecil.png', 16, 16),
        ] as $file) {
            $this->actingAs($admin)->post('/admin/identitas', ['logo' => $file])->assertSessionHasErrors('logo');
        }
        $this->assertSame([], Storage::disk('local')->files('branding'));
    }

    public function test_selain_superadmin_tidak_bisa_membuka_atau_mengubah(): void
    {
        foreach (['adminweb@spbe.test', 'pimpinan@spbe.test', 'verifikasi@spbe.test', 'opd.bkd@spbe.test'] as $email) {
            $this->actingAs($this->u($email))->get('/admin/identitas')->assertForbidden();
            $this->actingAs($this->u($email))->post('/admin/identitas', ['name' => 'Dibajak'])->assertForbidden();
        }
        $this->get('/beranda')->assertInertia(fn (Assert $p) => $p->where('app.name', config('portal.branding.name')));
    }

    public function test_nama_terlalu_panjang_ditolak(): void
    {
        $this->actingAs($this->u('superadmin@spbe.test'))->post('/admin/identitas', ['name' => str_repeat('a', 41)])
            ->assertSessionHasErrors('name');
    }
}
