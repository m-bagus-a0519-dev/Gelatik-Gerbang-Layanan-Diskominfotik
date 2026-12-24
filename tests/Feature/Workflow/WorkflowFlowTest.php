<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\CatalogApp;
use App\Models\User;
use App\Models\FeatureSwitch;
use App\Models\PackageItem;
use App\Models\RequestItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Workflow\DefinitionValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Alur bisnis yang berhasil: pengajuan, paralel, multi-fase, masa jeda, tinjau ulang, pembatalan, darurat.
 * Penolakan (status/hak salah) ada di WorkflowGuardTest.
 */
class WorkflowFlowTest extends WorkflowTestCase
{
    public function test_pengajuan_membuat_tiket_dan_tahap_paralel_saat_pengajuan_langsung_siap(): void
    {
        $r = $this->submit('APP');
        $this->assertMatchesRegularExpression('/^KOMINFOTIK-\d{4}-\d{4}$/', $r->ticket_no);
        $this->assertSame('verifikasi', $r->status);
        $this->assertSame('ready', $this->st($r, 'f1.ver')->status);
        $this->assertSame('ready', $this->st($r, 'telaah_data')->status, 'Telaah data mulai saat pengajuan (@start)');
        $this->assertSame('waiting', $this->st($r, 'f1.kons')->status);
        $this->assertSame(3, $r->phases()->count());
        $this->assertSame(2, CardInstance::where('service_request_id', $r->id)->where('purpose', 'service')->where('status', 'responded')->count(), 'Dua kartu layanan fase 1 terisi dari formulir');
    }

    public function test_tahap_setelah_verifikasi_menunggu_sampai_berkas_lengkap(): void
    {
        $r = $this->submit('SUB');
        $this->assertSame('waiting', $this->st($r, 'dns')->status);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'oke');
        $this->assertSame('ready', $this->st($r, 'dns')->status);
        $this->assertSame('diproses', $r->fresh()->status);
    }

    public function test_alur_tiga_fase_lengkap_sampai_selesai_dan_inventaris_diperbarui(): void
    {
        $item = PackageItem::where('name', 'Data dari katalog')->first();
        $app = CatalogApp::whereNotNull('data_description')->first();
        $r = $this->submit('APP', 'opd.dinkes@spbe.test', [['package_item_id' => $item->id, 'stage_key' => 'telaah_data', 'data' => ['catalog_app_id' => $app->id, 'keperluan' => 'x']]]);

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->e->decideItem(RequestItem::where('service_request_id', $r->id)->first(), $this->st($r, 'telaah_data'), 'approved', null);
        $this->e->complete($this->st($r, 'telaah_data'), 'serah terima');
        $this->assertSame('ready', $this->st($r, 'f1.kons')->status);

        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat pertimbangan teknis', UploadedFile::fake()->create('s.pdf', 5), null, null);
        $r->refresh();
        $this->assertSame('jeda', $r->status, 'Fase 2 menunggu OPD');
        $this->assertSame('Pengembangan', CatalogApp::find($r->catalog_app_id)->status);
        $this->assertSame('ready', $this->st($r, 'akses_data')->status, 'Tahap masa jeda opsional berjalan karena ada data disetujui');
        $this->assertTrue($this->st($r, 'akses_data')->gap);

        // Kartu pembuka tidak bisa dikirim sebelum kartu lain di fase itu diisi
        $opening = CardInstance::where('service_request_id', $r->id)->where('purpose', 'opening')->first();
        $this->actingAs(User::where('email', 'opd.dinkes@spbe.test')->first());
        try {
            $this->e->respondCard($opening, ['catatan' => 'x'], [], auth()->user());
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException) {
        }
        $this->respondAll($r);
        $this->assertSame('verifikasi', $r->fresh()->status);

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban', 'uji_keamanan' => 'uji.keamanan'] as $key => $user) {
            $this->assertSame('ready', $this->st($r, $key)->status, "{$key} paralel setelah verifikasi");
            $this->as("{$user}@spbe.test");
            $this->e->accept($this->st($r, $key));
            // S-6: isian akses lingkungan uji sudah dikumpulkan kartu layanan serah terima, jadi kartu paket tidak muncul lagi.
            $this->assertSame('in_progress', $this->st($r, $key)->status, 'Kartu akses lingkungan uji tidak dimunculkan ulang');
            $this->respondAll($r, $key);
            $this->as("{$user}@spbe.test");
            $this->e->complete($this->st($r, $key), null, 'berhasil', 'lolos', $this->outputs($key));
        }
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f2.kons'), 'Berita acara', null, 'https://contoh.go.id/ba', null);
        $r->refresh();
        $this->assertSame('f3', $r->current_phase);
        $this->assertSame('verifikasi', $r->status, 'Fase 3 dibuka otomatis');

        $this->e->verify($this->st($r, 'f3.ver'), ['integrasi']);
        $this->assertSame('skipped', $this->st($r, 'deployment')->status);
        $this->assertSame('waiting', $this->st($r, 'integrasi')->status, 'Integrasi menunggu PSE');
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 'registrasi_pse'));
        $this->respondAll($r, 'registrasi_pse');
        $this->as('pse@spbe.test');
        $this->e->complete($this->st($r, 'registrasi_pse'), null);
        $this->assertSame('ready', $this->st($r, 'integrasi')->status);
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'integrasi'));
        $this->respondAll($r, 'integrasi');
        $this->as('ids@spbe.test');
        $this->e->complete($this->st($r, 'integrasi'), null);
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f3.kons'), 'SK beroperasi', null, 'https://contoh.go.id/sk', null);

        $r->refresh();
        $this->assertSame('selesai', $r->status);
        $this->assertSame(100, $r->progress());
        $this->assertSame('Aktif', CatalogApp::find($r->catalog_app_id)->status);
        $this->assertSame(3, $r->results()->count());
    }

    public function test_aksi_inventaris_tidak_jalan_bila_sakelar_mati(): void
    {
        FeatureSwitch::where('key', 'aksi_inventaris')->first()->update(['status' => 'inactive']);
        $r = $this->submit('APP');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->e->complete($this->st($r, 'telaah_data'), null);
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat', null, 'https://x.go.id', null);
        $this->assertNull($r->fresh()->catalog_app_id);
        $this->assertSame('skipped', $this->st($r, 'akses_data')->status, 'Tanpa data disetujui, tahap jeda opsional dilewati');
    }

    public function test_berkas_dikembalikan_ke_opd_tahap_paralel_diberi_tahu_lalu_perbaikan_masuk(): void
    {
        $r = $this->submit('APP');
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Surat belum ditandatangani');
        $this->assertSame('perbaikan', $r->fresh()->status);
        $this->assertSame('berkas_dikembalikan', $this->st($r, 'telaah_data')->notice);
        $this->assertSame('in_progress', $this->st($r, 'telaah_data')->status, 'Tim paralel tetap jalan');

        $this->respondAll($r);
        $this->assertSame('verifikasi', $r->fresh()->status);
        $this->assertSame('in_progress', $this->st($r, 'f1.ver')->status);
        $this->assertNull($this->st($r, 'telaah_data')->notice);
    }

    public function test_tinjau_ulang_ke_tahap_sebelumnya(): void
    {
        $r = $this->submit('APP');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->e->complete($this->st($r, 'telaah_data'), null);
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat', null, 'https://x.go.id', null);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        $this->as('uji.fungsi@spbe.test');
        $this->e->accept($this->st($r, 'uji_fungsi'));
        $this->respondAll($r, 'uji_fungsi');

        // Tim uji mengembalikan ke verifikasi -> berkas kembali ke OPD
        $this->as('uji.fungsi@spbe.test');
        $this->e->sendBack($this->st($r, 'uji_fungsi'), 'f2.ver', 'Manual pengguna tidak sesuai versi aplikasi');
        $this->assertSame('perbaikan', $r->fresh()->status);
        $this->assertSame(1, CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->where('status', 'open')->count());
    }

    public function test_tinjau_ulang_antar_tim_dan_klarifikasi_opd(): void
    {
        // Definisi khusus: tim B menunggu tim A
        $svc = Service::where('code', 'SUB')->first();
        $def = $svc->activeVersion->definition;
        $def['phases'][0]['stages'][] = ['key' => 'cek', 'team' => 'SANDI', 'package' => 'sandi-tte', 'name' => 'Cek sertifikat', 'after' => ['dns']];
        $v = ServiceVersion::create(['service_id' => $svc->id, 'number' => 2, 'status' => 'published', 'definition' => $def]);
        $svc->update(['active_version_id' => $v->id]);

        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $this->e->complete($this->st($r, 'dns'), 'selesai');
        $this->as('sandi@spbe.test');
        $this->e->accept($this->st($r, 'cek'));
        $this->e->sendBack($this->st($r, 'cek'), 'dns', 'IP tujuan salah');
        $this->assertSame('review', $this->st($r, 'dns')->status);
        $this->assertSame('menunggu_tinjauan', $this->st($r, 'cek')->notice);

        $this->as('infra@spbe.test');
        $this->e->resolveReview($this->st($r, 'dns'), 'need_opd', 'Mohon konfirmasi IP server');
        $this->assertSame('waiting_opd', $this->st($r, 'dns')->status);
        $this->respondAll($r, 'dns');
        $this->assertSame('review', $this->st($r, 'dns')->status);
        $this->as('infra@spbe.test');
        $this->e->resolveReview($this->st($r, 'dns'), 'fixed', 'IP diperbaiki');
        $this->assertSame('done', $this->st($r, 'dns')->status);
        $this->assertNull($this->st($r, 'cek')->notice);
    }

    public function test_pembatalan_menghentikan_semua_tahap(): void
    {
        $r = $this->submit('APP');
        $this->e->cancel($r, 'Tidak jadi');
        $r->refresh();
        $this->assertSame('dibatalkan', $r->status);
        $this->assertSame(0, $r->stages()->whereNotIn('status', ['stopped', 'done', 'skipped'])->count());
    }

    public function test_layanan_darurat_diloloskan_otomatis(): void
    {
        $r = $this->submit('INS', 'opd.dinkes@spbe.test');
        $this->assertSame('done', $this->st($r, 'f1.ver')->status);
        $this->assertSame('ready', $this->st($r, 'tanggap')->status);
        $this->assertSame('diproses', $r->fresh()->status);
    }

    public function test_tahap_tidak_bisa_diselesaikan_bila_kartu_opd_belum_direspons(): void
    {
        $r = $this->submit('PSE', 'opd.bappeda@spbe.test');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 'registrasi_pse'));
        $this->expectException(ValidationException::class);
        $this->e->complete($this->st($r, 'registrasi_pse'), null);
    }

    public function test_validator_menemukan_masalah_definisi(): void
    {
        $v = new DefinitionValidator;
        $this->assertSame([], $v->validate(Service::where('code', 'APP')->first()->activeVersion->definition));
        $issues = $v->validate(['verification_mode' => 'manual', 'phases' => [
            ['key' => 'f1', 'name' => 'A', 'opened_by' => 'submission', 'stages' => [
                ['key' => 'a', 'team' => 'IDS', 'package' => 'uji-fungsi', 'name' => 'A', 'after' => ['b']],
                ['key' => 'b', 'team' => '', 'package' => '', 'name' => 'B', 'after' => ['a'], 'optional' => true],
            ]],
            ['key' => 'f2', 'name' => 'B', 'opened_by' => 'opd', 'stages' => []],
        ]]);
        $text = collect($issues)->pluck('message')->implode(' | ');
        $this->assertStringContainsString('bukan milik', $text);
        $this->assertStringContainsString('belum memilih tim', $text);
        $this->assertStringContainsString('perlu penjelasan', $text);
        $this->assertStringContainsString('melingkar', $text);
        $this->assertStringContainsString('ajakan ke OPD-nya', $text);
    }
}
