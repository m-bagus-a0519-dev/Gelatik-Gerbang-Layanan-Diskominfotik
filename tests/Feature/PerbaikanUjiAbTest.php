<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perbaikan temuan uji Tahap A dan B (15 Des): sesi, cache, bahasa validasi, halaman penolakan. */
class PerbaikanUjiAbTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_akun_nonaktif_langsung_keluar_dan_halaman_tidak_disimpan_peramban(): void
    {
        $u = User::where('email', 'ids@spbe.test')->first();
        $res = $this->actingAs($u)->get('/beranda')->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $u->update(['is_active' => false]);
        $this->get('/beranda')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_pesan_validasi_berbahasa_indonesia_dan_login_tanpa_peka_huruf(): void
    {
        $admin = User::where('email', 'adminweb@spbe.test')->first();
        $this->actingAs($admin)->post('/admin/pengguna', ['email' => 'x@spbe.test', 'role' => 'pegawai'])
            ->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
        auth()->logout();
        $this->post('/login', ['email' => 'IDS@spbe.test', 'password' => 'password'])->assertRedirect('/beranda');
    }

    public function test_penolakan_tampil_sebagai_halaman_berpenjelasan(): void
    {
        $res = $this->actingAs(User::where('email', 'opd.bkd@spbe.test')->first())->get('/penyusun');
        $res->assertForbidden();
        $this->assertSame('Error', $res->viewData('page')['component']);
    }
}
