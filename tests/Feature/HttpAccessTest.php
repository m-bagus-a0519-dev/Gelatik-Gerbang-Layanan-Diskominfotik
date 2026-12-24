<?php

namespace Tests\Feature;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/** Hak akses lewat HTTP dan semua halaman utama per peran bisa dibuka. */
class HttpAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Berkas contoh dari seeder ditulis ke disk palsu, bukan storage asli. */
    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_halaman_utama_setiap_peran_bisa_dibuka(): void
    {
        $pages = [
            'opd.dinkes@spbe.test' => ['/beranda', '/layanan', '/layanan/APP/ajukan', '/permohonan', '/permohonan/2', '/notifikasi'],
            'verifikasi@spbe.test' => ['/beranda', '/permohonan', '/permohonan/1', '/paket'],
            'uji.integrasi@spbe.test' => ['/beranda', '/permohonan', '/permohonan/2', '/paket'],
            'pimpinan@spbe.test' => ['/beranda', '/permohonan', '/permohonan/2', '/tim'],
            'koordinator.kiuf@spbe.test' => ['/beranda', '/permohonan/2', '/tim'],
            'adminweb@spbe.test' => ['/beranda', '/penyusun', '/penyusun/1/versi/1', '/paket/1', '/tim', '/admin/pengguna'],
            'superadmin@spbe.test' => ['/beranda', '/admin/sakelar', '/admin/audit', '/penyusun'],
        ];
        foreach ($pages as $email => $urls) {
            foreach ($urls as $url) {
                $this->actingAs($this->user($email))->get($url)->assertOk();
            }
        }
    }

    public function test_opd_hanya_melihat_permohonan_sendiri_dan_tidak_melihat_catatan_internal(): void
    {
        $bkd = $this->user('opd.bkd@spbe.test');
        $dinkesReq = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->first();
        $this->actingAs($bkd)->get("/permohonan/{$dinkesReq->id}")->assertForbidden();

        $res = $this->actingAs($this->user('opd.dinkes@spbe.test'))->get("/permohonan/{$dinkesReq->id}")->assertOk();
        $page = $res->viewData('page');
        $this->assertTrue(collect($page['props']['activities'])->every(fn ($a) => $a['internal'] === false));
        $this->assertSame([], $page['props']['inquiries']);
    }

    public function test_admin_tim_tidak_bisa_bertindak_atas_tahap_tim_lain(): void
    {
        $stage = RequestStage::where('stage_key', 'uji_keamanan')->firstOrFail();
        $this->actingAs($this->user('uji.beban@spbe.test'))->post("/tahap/{$stage->id}/accept")->assertForbidden();
        $this->actingAs($this->user('uji.keamanan@spbe.test'))->post("/tahap/{$stage->id}/accept")->assertRedirect();
        $this->assertSame('in_progress', $stage->fresh()->status, 'Isian akses uji sudah dari kartu layanan serah terima');
    }

    public function test_superadmin_bisa_intervensi_tetapi_tidak_bisa_halaman_opd(): void
    {
        $stage = RequestStage::where('stage_key', 'uji_keamanan')->firstOrFail();
        $sa = $this->user('superadmin@spbe.test');
        $this->actingAs($sa)->post("/tahap/{$stage->id}/accept")->assertRedirect();
        $this->assertSame('in_progress', $stage->fresh()->status);
        $this->actingAs($sa)->get('/layanan')->assertForbidden();
    }

    public function test_pengajuan_lewat_form_memvalidasi_kartu_wajib(): void
    {
        $this->actingAs($this->user('opd.bappeda@spbe.test'))
            ->post('/layanan/SUB/ajukan', ['title' => 'Subdomain baru'])
            ->assertSessionHasErrors();
        $this->assertSame(0, ServiceRequest::where('title', 'Subdomain baru')->count());
    }

    public function test_pimpinan_mengirim_teguran_dan_tim_menjawab(): void
    {
        $r = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->first();
        $team = RequestStage::where('service_request_id', $r->id)->where('stage_key', 'uji_beban')->first()->team_id;
        $this->actingAs($this->user('pimpinan@spbe.test'))->post("/permohonan/{$r->id}/pertanyaan", ['kind' => 'teguran', 'message' => 'Mohon dipercepat', 'team_id' => $team])->assertRedirect();
        $q = $r->inquiries()->where('kind', 'teguran')->first();
        $this->actingAs($this->user('uji.fungsi@spbe.test'))->post("/pertanyaan/{$q->id}/jawab", ['answer' => 'x'])->assertForbidden();
        $this->actingAs($this->user('uji.beban@spbe.test'))->post("/pertanyaan/{$q->id}/jawab", ['answer' => 'Menunggu data OPD'])->assertRedirect();
        $this->assertSame('Menunggu data OPD', $q->fresh()->answer);
    }

    public function test_penyusun_menyimpan_draf_dan_menolak_terbit_bila_ada_masalah(): void
    {
        $admin = $this->user('adminweb@spbe.test');
        $this->actingAs($admin)->post('/penyusun', ['name' => 'Hosting aplikasi', 'template' => 'A'])->assertRedirect();
        $svc = \App\Models\Service::where('name', 'Hosting aplikasi')->first();
        $v = $svc->versions()->first();
        $this->actingAs($admin)->post("/penyusun/{$svc->id}/versi/{$v->id}/terbitkan")->assertSessionHas('error');

        $def = \App\Support\ServiceTemplates::definition('A'); // bentuk lama tetap diterima (berkas impor lama), lalu disimpan sebagai gambar
        $def['phases'][0]['stages'][0] = ['key' => 'tahap_1', 'team' => 'INFRA-DEP', 'package' => 'infra-deploy', 'name' => 'Deployment', 'after' => ['ver']];
        $this->actingAs($admin)->put("/penyusun/{$svc->id}/versi/{$v->id}", ['definition' => $def, 'service' => ['name' => 'Hosting aplikasi']])->assertRedirect();
        $this->actingAs($admin)->post("/penyusun/{$svc->id}/versi/{$v->id}/terbitkan")->assertSessionHas('success');
        $this->assertSame($v->id, $svc->fresh()->active_version_id);
        $this->actingAs($admin)->put("/penyusun/{$svc->id}/versi/{$v->id}", ['definition' => $def, 'service' => ['name' => 'x']])->assertStatus(422);
    }

    public function test_superadmin_terakhir_tidak_bisa_dinonaktifkan(): void
    {
        $sa = $this->user('superadmin@spbe.test');
        $this->actingAs($sa)->put("/admin/pengguna/{$sa->id}", ['name' => $sa->name, 'email' => $sa->email, 'role' => 'superadmin', 'is_active' => false])
            ->assertSessionHasErrors('is_active'); // UA-4: akun sendiri tidak bisa dinonaktifkan
        $this->assertTrue($sa->fresh()->is_active);
    }

    public function test_unduhan_lampiran_dicek_haknya(): void
    {
        $att = \App\Models\Attachment::where('service_request_id', ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->value('id'))->first();
        Storage::put($att->path, 'isi'); // basis data in-memory dipakai ulang antartes; berkasnya ditulis ulang di disk palsu
        $this->actingAs($this->user('opd.bkd@spbe.test'))->get("/lampiran/{$att->id}")->assertForbidden();
        $this->actingAs($this->user('verifikasi@spbe.test'))->get("/lampiran/{$att->id}")->assertOk();
    }

    public function test_pengajuan_lewat_form_berhasil_dengan_item_dan_berkas(): void
    {
        $item = \App\Models\PackageItem::where('name', 'Subdomain baru')->first();
        $this->actingAs($this->user('opd.bappeda@spbe.test'))->post('/layanan/SUB/ajukan', [
            'title' => 'Subdomain uji form',
            'items' => [['package_item_id' => $item->id, 'stage_key' => 'dns', 'data' => ['subdomain' => 'ujiform']]],
            'cards' => ['s_surat' => ['ringkasan' => 'Perlu subdomain']],
            'files' => ['s_surat' => ['surat' => \Illuminate\Http\UploadedFile::fake()->create('surat.pdf', 5)]],
        ])->assertRedirect();
        $r = ServiceRequest::where('title', 'Subdomain uji form')->firstOrFail();
        $this->assertSame('verifikasi', $r->status);
        $this->assertSame(1, $r->items()->count());

        $this->actingAs($this->user('opd.bappeda@spbe.test'))->post('/layanan/SUB/ajukan', [
            'title' => 'Item salah', 'items' => [['package_item_id' => $item->id, 'stage_key' => 'tahap_palsu', 'data' => []]],
        ])->assertSessionHasErrors('items.0');
    }
}
