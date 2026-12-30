<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\FeatureSwitch;
use App\Models\Opd;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Support\Bundle\ServiceBundle;
use App\Support\SupervisorDashboard;
use App\Workflow\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Tests\TestCase;
use ZipArchive;

/** Ekspor dan impor susunan layanan, serta pemasangan portal kosong (docs/27). */
class ServiceBundleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private array $tmp = [];

    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Seeder hanya jalan sekali per proses, sedangkan disk palsu kosong lagi di tiap tes.
        DocumentTemplate::all()->each(fn ($t) => Storage::put($t->path, file_get_contents(database_path('seeders/files/'.$t->original_name))));
        $this->artisan('portal:migrasi-tugas-tim');
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->tmp, 'is_file'));
        parent::tearDown();
    }

    private function u(string $e): User
    {
        return User::where('email', "{$e}@spbe.test")->firstOrFail();
    }

    private function bundle(?array $ids = null): UploadedFile
    {
        $this->tmp[] = $path = ServiceBundle::build($ids);

        return new UploadedFile($path, 'layanan.zip', 'application/zip', null, true);
    }

    /** ZIP yang isinya diubah, untuk menguji penolakan. */
    private function tampered(callable $change): UploadedFile
    {
        $f = $this->bundle();
        $zip = new ZipArchive;
        $zip->open($f->getRealPath());
        $d = json_decode($zip->getFromName('layanan.json'), true);
        $zip->addFromString('layanan.json', json_encode($change($d)));
        $zip->close();

        return $f;
    }

    /** Portal asli yang baru dipasang: tanpa data contoh, ID-nya sengaja digeser agar rujukan lama pasti salah. */
    private function freshPortal(): User
    {
        foreach (['activities', 'notifications', 'request_links', 'results', 'stage_outputs', 'stage_designations', 'stage_parts', 'attachments', 'card_instances', 'inquiries', 'request_items', 'request_stages',
            'request_phases', 'service_requests', 'service_versions', 'services', 'cards', 'package_items', 'packages', 'document_templates', 'announcement_opd', 'announcements', 'supervision_scopes', 'team_memberships',
            'users', 'teams', 'catalog_apps', 'opds', 'feature_switches'] as $t) {
            DB::table($t)->delete();
        }
        Storage::fake();
        Once::flush();
        $this->artisan('portal:pasang', ['email' => 'admin@contoh.go.id', 'nama' => 'Admin Utama'])->assertSuccessful();
        for ($i = 0; $i < 7; $i++) {
            $t = Team::create(['code' => "GESER{$i}", 'name' => 'Geser']);
            $p = Package::create(['team_id' => $t->id, 'code' => "geser-{$i}", 'name' => 'Geser']);
            PackageItem::create(['package_id' => $p->id, 'name' => 'Geser', 'fields' => []]);
            DocumentTemplate::create(['team_id' => $t->id, 'name' => 'Geser']);
            $t->delete();
        }

        return User::firstOrFail();
    }

    public function test_susunan_pindah_utuh_ke_portal_kosong_dan_bisa_dipakai(): void
    {
        $shape = fn () => Service::orderBy('code')->get()->map(fn ($s) => [$s->code, $s->name, $s->allow_letter, $s->require_items, $s->bot_mode, $s->estimate_label])->all();
        $before = $shape();
        $counts = [Package::count(), Card::count(), PackageItem::count(), Team::count()];
        $file = $this->bundle();

        $admin = $this->freshPortal();
        $this->actingAs($admin)->post('/penyusun/bundel/periksa', ['file' => $file])->assertOk()->assertJsonPath('services.0.exists', false);
        $this->post('/penyusun/bundel', ['file' => $this->reopen($file), 'services' => array_column($before, 0)])->assertSessionHasNoErrors();

        $this->assertSame($before, $shape());
        $this->assertSame($counts, [Package::count(), Card::count(), PackageItem::count(), Team::count()]);
        $this->assertSame([0, 0, 1], [ServiceRequest::count(), TeamMembership::count(), User::count()], 'Permohonan, anggota, dan akun tidak ikut.');
        $this->assertSame(0, Service::where('is_active', true)->count(), 'Semua masuk sebagai draf.');
        $this->assertSame('INFRA', Team::where('code', 'INFRA-DEP')->first()->parent->code);

        // Rujukan menunjuk isi portal ini: template ada berkasnya, kebutuhan milik tugas tim yang benar.
        $sub = Service::where('code', 'SUB')->first();
        $v = $sub->versions()->first();
        $phase = $v->definition['phases'][0];
        $this->assertSame([PackageItem::whereHas('package', fn ($q) => $q->where('code', 'infra-subdomain'))->value('id')], $phase['items']);
        $tpl = DocumentTemplate::findOrFail($phase['service_cards'][0]['components'][0]['template_id']);
        $this->assertSame('Template surat permohonan', $tpl->name);
        Storage::assertExists($tpl->path);
        $this->assertSame($phase['items'][0], Package::where('code', 'infra-subdomain')->first()->needs[0]['legacy_item_id']);

        // Belum ada anggota tim: tidak bisa terbit. Setelah ada, layanan berjalan sampai diajukan.
        $this->post("/penyusun/{$sub->id}/versi/{$v->id}/terbitkan")->assertSessionHas('error');
        foreach (['VER', 'INFRA-DEP'] as $code) {
            $w = User::create(['name' => $code, 'email' => strtolower($code).'@contoh.go.id', 'password' => 'x', 'role' => 'pegawai']);
            TeamMembership::create(['user_id' => $w->id, 'team_id' => Team::where('code', $code)->value('id'), 'role' => 'anggota']);
        }
        $this->post("/penyusun/{$sub->id}/versi/{$v->id}/terbitkan")->assertSessionHas('success');
        $opd = User::create(['name' => 'OPD', 'email' => 'opd@contoh.go.id', 'password' => 'x', 'role' => 'opd', 'opd_id' => Opd::value('id'), 'email_verified_at' => now()]);
        $this->actingAs($opd->fresh())->get('/layanan/SUB/ajukan')->assertOk();
        $r = ServiceRequest::create(['service_id' => $sub->id, 'service_version_id' => $v->id, 'opd_id' => $opd->opd_id, 'user_id' => $opd->id, 'title' => 'Uji']);
        app(WorkflowEngine::class)->submit($r, [['package_item_id' => $phase['items'][0], 'stage_key' => 'dns', 'data' => ['subdomain' => 'uji']]], [], []);
        $this->assertSame('verifikasi', $r->fresh()->status);
    }

    private function reopen(UploadedFile $f): UploadedFile
    {
        return new UploadedFile($f->getPathname(), 'layanan.zip', 'application/zip', null, true);
    }

    public function test_semua_layanan_contoh_bisa_terbit_ulang_setelah_diimpor(): void
    {
        $file = $this->bundle();
        $this->actingAs($this->u('adminweb'));
        $published = Service::whereNotNull('active_version_id')->pluck('code')->all();
        $active = ServiceVersion::where('status', 'published')->pluck('definition', 'id')->all();
        $this->post('/penyusun/bundel', ['file' => $file, 'services' => $published])->assertSessionHasNoErrors();

        $this->assertEquals($active, ServiceVersion::where('status', 'published')->pluck('definition', 'id')->all(), 'Versi terbit tidak berubah.');
        foreach (Service::whereIn('code', $published)->get() as $s) {
            $draft = $s->versions()->where('status', 'draft')->firstOrFail();
            $this->assertEquals($s->activeVersion->definition, $draft->definition, "Draf {$s->code} sama dengan versi asalnya.");
            $this->post("/penyusun/{$s->id}/versi/{$draft->id}/terbitkan")->assertSessionHas('success');
        }
    }

    public function test_tugas_tim_yang_sudah_ada_hanya_ditimpa_bila_diminta(): void
    {
        $file = $this->bundle();
        $pkg = Package::where('code', 'infra-subdomain')->first();
        $item = $pkg->items()->value('id');
        $pkg->update(['name' => 'Nama baru']);
        $this->actingAs($this->u('adminweb'))->post('/penyusun/bundel', ['file' => $file, 'services' => []])->assertSessionHasNoErrors();
        $this->assertSame('Nama baru', $pkg->fresh()->name);
        $this->post('/penyusun/bundel', ['file' => $this->reopen($file), 'services' => [], 'update_tasks' => true])->assertSessionHasNoErrors();
        $this->assertNotSame('Nama baru', $pkg->fresh()->name);
        $this->assertSame($item, $pkg->items()->value('id'), 'Kebutuhan yang dirujuk permohonan lama tetap baris yang sama.');
        $this->assertSame(5, DocumentTemplate::count(), 'Template yang isinya sama tidak digandakan.');
    }

    /** docs/28 R0: tulisan tugas ikut pindah; berkas lama tanpa tulisan diisi dari daftar kebutuhannya. */
    public function test_tulisan_tugas_ikut_dan_berkas_lama_diterjemahkan(): void
    {
        Package::where('code', 'pse-registrasi')->update(['request_detail' => 'Tulisan asli']);
        $baru = $this->bundle();
        $lama = $this->tampered(function ($d) {
            foreach ($d['packages'] as &$p) {
                unset($p['request_detail'], $p['requirements']);
            }

            return $d;
        });
        Package::where('code', 'pse-registrasi')->update(['request_detail' => null, 'requirements' => null]);
        $impor = fn ($f) => $this->actingAs($this->u('adminweb'))->post('/penyusun/bundel', ['file' => $f, 'services' => [], 'update_tasks' => true])->assertSessionHasNoErrors();
        $impor($baru);
        $this->assertSame('Tulisan asli', Package::where('code', 'pse-registrasi')->value('request_detail'));
        $impor($lama);
        $p = Package::where('code', 'pse-registrasi')->first();
        $this->assertStringContainsString('- Nama sistem elektronik', $p->request_detail);
        $this->assertSame('- Laporan teknis uji keamanan (dari tim lain)', $p->requirements);
    }

    public function test_ekspor_sebagian_hanya_membawa_yang_dibutuhkan(): void
    {
        $f = $this->bundle([Service::where('code', 'SUB')->value('id')]);
        $zip = new ZipArchive;
        $zip->open($f->getRealPath());
        $raw = $zip->getFromName('layanan.json');
        $d = json_decode($raw, true);
        $this->assertSame(['infra-subdomain'], array_column($d['packages'], 'code'));
        $this->assertEqualsCanonicalizing(['VER', 'INFRA', 'INFRA-DEP'], array_column($d['teams'], 'code'));
        $this->assertStringNotContainsString('@spbe.test', $raw);
    }

    public function test_berkas_salah_ditolak_tanpa_mengubah_apa_pun(): void
    {
        $this->actingAs($this->u('adminweb'));
        $state = fn () => [Service::count(), ServiceVersion::count(), Team::count(), Package::count(), DocumentTemplate::count()];
        $before = $state();
        $send = fn (UploadedFile $f) => $this->post('/penyusun/bundel', ['file' => $f, 'services' => ['SUB', 'APP'], 'update_tasks' => true])->assertSessionHasErrors('file');
        $send(UploadedFile::fake()->create('layanan.zip', 5));
        $send(UploadedFile::fake()->create('layanan.json', 5));
        $send($this->tampered(fn ($d) => ['format' => 'lain'] + $d));
        $send($this->tampered(fn ($d) => ['format_version' => 99] + $d));
        $send($this->tampered(function ($d) {
            $d['templates'][0]['file'] = '../../.env';

            return $d;
        }));
        $send($this->tampered(function ($d) {
            $d['teams'][] = ['id' => 999, 'code' => 'BARU', 'name' => 'Baru', 'kind' => 'layanan', 'parent' => null];
            $d['packages'][0]['cards'][0]['components'][0]['type'] = 'skrip';

            return $d;
        }));
        $send($this->tampered(function ($d) {
            $d['services'] = array_map(fn ($s) => ['definition' => ['phases' => 'rusak']] + $s, $d['services']);

            return $d;
        }));
        $this->assertSame($before, $state());
    }

    public function test_hanya_pengelola_layanan_yang_boleh(): void
    {
        $f = $this->bundle();
        foreach (['opd.bkd', 'verifikasi', 'pimpinan', 'infra'] as $e) {
            $this->actingAs($this->u($e))->get('/penyusun/bundel')->assertForbidden();
            $this->post('/penyusun/bundel', ['file' => $this->reopen($f)])->assertForbidden();
        }
        $this->actingAs($this->u('adminweb'))->get('/penyusun/bundel')->assertOk()->assertDownload();
    }

    public function test_pemasangan_portal_kosong_hanya_sekali(): void
    {
        $this->artisan('portal:pasang', ['email' => 'x@contoh.go.id', 'nama' => 'X'])->assertFailed();
        $admin = $this->freshPortal();
        $this->assertSame(['superadmin', 1], [$admin->role->value, User::count()]);
        $this->assertGreaterThan(5, Opd::count());
        $this->assertTrue(FeatureSwitch::where('key', 'modul_api')->exists());
        foreach (['/beranda', '/penyusun', '/tim', '/admin/pengguna', '/permohonan', '/admin/sakelar'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    /** SQLite menyembunyikan kolom yang salah tulis, sehingga pita darurat dulu selalu kosong. */
    public function test_layanan_darurat_tampil_di_beranda_pimpinan(): void
    {
        $r = ServiceRequest::whereHas('version', fn ($q) => $q->where('definition->verification_mode', 'auto'))->first();
        $this->assertNotNull($r);
        $r->update(['status' => 'diproses', 'submitted_at' => now()]);
        $this->assertContains($r->id, array_column(SupervisorDashboard::for($this->u('pimpinan'))['emergencies'], 'id'));
    }
}
