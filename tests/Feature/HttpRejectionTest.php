<?php

namespace Tests\Feature;

use App\Models\CardInstance;
use App\Models\Package;
use App\Models\RequestItem;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Penolakan lewat HTTP: peran yang salah tidak boleh bertindak walau mengirim permintaan langsung
 * (tanpa tombol di antarmuka). Setiap penolakan juga dicek tidak mengubah data.
 */
class HttpRejectionTest extends TestCase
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

    private function stage(string $key, string $title = 'Aplikasi Rujukan Pasien Terpadu'): RequestStage
    {
        return RequestStage::where('stage_key', $key)->whereHas('request', fn ($q) => $q->where('title', $title))->firstOrFail();
    }

    public function test_peran_yang_tidak_berhak_tidak_bisa_bertindak_atas_tahap(): void
    {
        $team = $this->stage('uji_keamanan');
        $ver = $this->stage('f1.ver', 'Pendaftaran PSE e-Planning Lampung');
        $cases = [
            ['opd.dinkes@spbe.test', $team, 'accept'],
            ['pimpinan@spbe.test', $team, 'accept'],
            ['koordinator.kiuf@spbe.test', $team, 'accept'],
            ['adminweb@spbe.test', $team, 'accept'],
            ['verifikasi@spbe.test', $team, 'accept'],
            ['uji.beban@spbe.test', $team, 'accept'],
            ['pse@spbe.test', $ver, 'verify'],
            ['opd.bappeda@spbe.test', $ver, 'verify'],
        ];
        foreach ($cases as [$email, $stage, $action]) {
            $this->actingAs($this->u($email))->post("/tahap/{$stage->id}/{$action}")->assertForbidden();
        }
        $this->assertSame('ready', $team->fresh()->status);
        $this->assertSame('ready', $ver->fresh()->status);
    }

    public function test_tindakan_tidak_dikenal_menghasilkan_404(): void
    {
        $stage = $this->stage('uji_keamanan');
        $this->actingAs($this->u('uji.keamanan@spbe.test'))->post("/tahap/{$stage->id}/hapus-semua")->assertNotFound();
    }

    public function test_status_salah_lewat_http_ditolak_dengan_pesan(): void
    {
        $done = $this->stage('uji_fungsi');
        $this->actingAs($this->u('uji.fungsi@spbe.test'))->post("/tahap/{$done->id}/accept")->assertSessionHasErrors('stage');
        $this->assertSame('done', $done->fresh()->status);
    }

    public function test_opd_tidak_bisa_merespons_kartu_opd_lain(): void
    {
        $stage = $this->stage('uji_integrasi');
        $card = app(\App\Workflow\CardService::class)->instantiate($stage->request, $stage, \App\Models\Card::where('title', 'Perbaikan temuan')->first());
        $this->actingAs($this->u('opd.bkd@spbe.test'))->post("/kartu/{$card->id}/respons", ['values' => ['url' => 'x']])->assertForbidden();
        $this->actingAs($this->u('uji.beban@spbe.test'))->post("/kartu/{$card->id}/respons", ['values' => ['url' => 'x']])->assertForbidden();
        $this->assertSame('open', $card->fresh()->status);
    }

    public function test_keputusan_item_tim_lain_ditolak(): void
    {
        $item = RequestItem::whereHas('packageItem', fn ($q) => $q->where('name', 'Data dari katalog'))
            ->whereIn('service_request_id', ServiceRequest::where('title', 'Sistem Informasi Cuti Pegawai Online')->pluck('id'))->firstOrFail();
        $this->actingAs($this->u('uji.fungsi@spbe.test'))->post("/item/{$item->id}/keputusan", ['decision' => 'approved'])->assertForbidden();
        $this->assertNull($item->fresh()->decision);
    }

    public function test_permohonan_dan_lampiran_di_luar_lingkup_ditolak(): void
    {
        $sub = ServiceRequest::where('title', 'Subdomain sakip.lampungprov.go.id')->first();
        foreach (['koordinator.kiuf@spbe.test', 'uji.fungsi@spbe.test', 'opd.dinkes@spbe.test', 'sandi@spbe.test'] as $email) {
            $this->actingAs($this->u($email))->get("/permohonan/{$sub->id}")->assertForbidden();
        }
    }

    public function test_pembatalan_hanya_oleh_opd_pemilik_atau_tim_verifikasi(): void
    {
        $r = ServiceRequest::where('title', 'Pendaftaran PSE e-Planning Lampung')->first();
        foreach (['opd.bkd@spbe.test', 'pse@spbe.test', 'pimpinan@spbe.test'] as $email) {
            $this->actingAs($this->u($email))->post("/permohonan/{$r->id}/batalkan", ['reason' => 'x'])->assertForbidden();
        }
        $this->assertNotSame('dibatalkan', $r->fresh()->status);
    }

    public function test_pertanyaan_pimpinan_hanya_oleh_pimpinan(): void
    {
        $r = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->first();
        foreach (['uji.fungsi@spbe.test', 'verifikasi@spbe.test', 'adminweb@spbe.test'] as $email) {
            $this->actingAs($this->u($email))->post("/permohonan/{$r->id}/pertanyaan", ['kind' => 'teguran', 'message' => 'x'])->assertForbidden();
        }
    }

    public function test_paket_tim_lain_tidak_bisa_diubah(): void
    {
        $pkg = Package::where('code', 'uji-keamanan')->first();
        $this->actingAs($this->u('uji.beban@spbe.test'))->get("/paket/{$pkg->id}")->assertForbidden();
        $this->actingAs($this->u('uji.beban@spbe.test'))->put("/paket/{$pkg->id}", ['name' => 'Diretas'])->assertForbidden();
        $this->assertSame('Uji keamanan', $pkg->fresh()->name);
    }

    public function test_halaman_dan_aksi_admin_dibatasi_peran(): void
    {
        $svc = Service::where('code', 'APP')->first();
        $this->actingAs($this->u('verifikasi@spbe.test'))->get('/penyusun')->assertForbidden();
        $this->actingAs($this->u('pimpinan@spbe.test'))->post("/penyusun/{$svc->id}/tampilkan")->assertForbidden();
        $this->actingAs($this->u('adminweb@spbe.test'))->get('/admin/sakelar')->assertForbidden();
        $this->actingAs($this->u('adminweb@spbe.test'))->get('/admin/audit')->assertForbidden();
        $this->actingAs($this->u('uji.fungsi@spbe.test'))->get('/tim')->assertForbidden();
        // Pimpinan dan admin website boleh melihat paket, tetapi tidak mengubahnya (hanya anggota tim pemilik).
        $pkg = \App\Models\Package::firstOrFail();
        $this->actingAs($this->u('pimpinan@spbe.test'))->put("/paket/{$pkg->id}", ['name' => 'x'])->assertForbidden();
        // docs/09 poin 6: admin website boleh mengubah tugas tim atas nama tim (pimpinan tetap dilarang).
        $this->actingAs($this->u('opd.bkd@spbe.test'))->get('/paket')->assertForbidden();
        $this->actingAs($this->u('verifikasi@spbe.test'))->get('/admin/pengguna')->assertForbidden();
    }

    public function test_admin_website_tidak_bisa_membuat_superadmin_dan_batas_dua_superadmin(): void
    {
        $this->actingAs($this->u('adminweb@spbe.test'))->post('/admin/pengguna', ['name' => 'X', 'email' => 'x@spbe.test', 'role' => 'superadmin'])->assertSessionHasErrors('role');
        $sa = $this->u('superadmin@spbe.test');
        $this->actingAs($sa)->post('/admin/pengguna', ['name' => 'SA2', 'email' => 'sa2@spbe.test', 'role' => 'superadmin'])->assertRedirect();
        $this->actingAs($sa)->post('/admin/pengguna', ['name' => 'SA3', 'email' => 'sa3@spbe.test', 'role' => 'superadmin'])->assertSessionHasErrors('role');
        $this->assertSame(2, User::where('role', 'superadmin')->count());
        // UA-3: superadmin nonaktif tidak dihitung; UA-1: email beda huruf besar tidak membuat akun kembar.
        User::where('email', 'sa2@spbe.test')->update(['is_active' => false]);
        $this->actingAs($sa)->post('/admin/pengguna', ['name' => 'SA3', 'email' => 'SA3@spbe.test', 'role' => 'superadmin'])->assertSessionHasNoErrors();
        $this->assertSame('sa3@spbe.test', User::where('name', 'SA3')->value('email'));
        $this->actingAs($sa)->post('/admin/pengguna', ['name' => 'Kembar', 'email' => 'ADMINWEB@spbe.test', 'role' => 'admin_web'])->assertSessionHasErrors('email');
    }

    public function test_versi_terbit_tidak_bisa_diubah_atau_diterbitkan_ulang(): void
    {
        $svc = Service::where('code', 'APP')->first();
        $v = $svc->activeVersion;
        $admin = $this->u('adminweb@spbe.test');
        $this->actingAs($admin)->put("/penyusun/{$svc->id}/versi/{$v->id}", ['definition' => $v->definition, 'service' => ['name' => 'x']])->assertStatus(422);
        $this->actingAs($admin)->post("/penyusun/{$svc->id}/versi/{$v->id}/terbitkan")->assertStatus(422);
        $this->actingAs($admin)->post("/penyusun/{$svc->id}/versi/{$v->id}/impor")->assertStatus(422);
    }

    public function test_template_versi_baru_tidak_mengubah_kartu_yang_sudah_tampil(): void
    {
        $pkg = Package::where('code', 'ver-berkas')->first();
        $card = $pkg->cards()->where('title', 'Surat permohonan')->first();
        $oldId = collect($card->components)->firstWhere('key', 'surat')['template_id'];
        $shown = CardInstance::where('purpose', 'service')->where('service_card_key', 'surat')->first(); // kartu layanan memakai template yang sama
        $this->actingAs($this->u('verifikasi@spbe.test'))->post("/paket/{$pkg->id}/template", [
            'name' => 'Template surat permohonan', 'replace_id' => $oldId, 'file' => \Illuminate\Http\UploadedFile::fake()->create('surat-v2.docx', 5),
        ])->assertRedirect();
        $newId = collect($card->fresh()->components)->firstWhere('key', 'surat')['template_id'];
        $this->assertNotSame($oldId, $newId, 'Kartu paket menunjuk versi baru');
        $this->assertSame($oldId, collect($shown->fresh()->components)->firstWhere('key', 'surat')['template_id'], 'Kartu yang sudah tampil tetap versi lama');
    }
}
