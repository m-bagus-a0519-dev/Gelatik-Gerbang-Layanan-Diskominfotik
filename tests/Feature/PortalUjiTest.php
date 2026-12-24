<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\CardInstance;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Devices;
use App\Support\StageStats;
use App\Support\TrialAccounts;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Portal uji (penanda dan sandi acak), keluarkan dari semua perangkat, berkas rahasia, dan saringan tertahan. */
class PortalUjiTest extends WorkflowTestCase
{
    public function test_penanda_hanya_tampil_di_portal_uji(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('data tidak asli');
        config(['portal.trial' => true]);
        $this->get('/login')->assertOk()->assertSee('Portal uji, data tidak asli');
        $this->as('opd.bkd@spbe.test');
        $this->get('/beranda')->assertSee('Portal uji, data tidak asli');
    }

    public function test_sandi_akun_contoh_diacak_hanya_di_portal_uji(): void
    {
        $file = sys_get_temp_dir().'/sandi-uji-'.uniqid().'.csv';
        $asli = User::create(['name' => 'Penguji', 'email' => 'penguji@lampungprov.go.id', 'role' => 'opd', 'password' => 'sandi-penguji']);
        $u = User::where('email', 'adminweb@spbe.test')->first();
        $this->artisan('portal:sandi-uji', ['berkas' => $file])->assertExitCode(1);
        $this->assertFileDoesNotExist($file);
        $this->assertTrue(Hash::check('password', $u->fresh()->password));

        config(['portal.trial' => true]);
        Devices::create($u, 'HP');
        $this->artisan('portal:sandi-uji', ['berkas' => $file])->assertExitCode(0);
        $rows = array_map(fn ($l) => str_getcsv($l, escape: ''), file($file, FILE_IGNORE_NEW_LINES));
        $this->assertCount(User::where('email', 'like', '%'.TrialAccounts::DOMAIN)->count() + 1, $rows);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        $sandi = collect($rows)->firstWhere(2, 'adminweb@spbe.test')[3];
        $this->assertTrue(Hash::check($sandi, $u->fresh()->password));
        $this->assertFalse(Hash::check('password', $u->fresh()->password));
        $this->assertSame(0, UserDevice::where('user_id', $u->id)->count());
        $this->assertTrue(Hash::check('sandi-penguji', $asli->fresh()->password), 'Akun penguji asli tidak disentuh');
        unlink($file);
    }

    public function test_keluarkan_dari_semua_perangkat_menurut_kewenangan(): void
    {
        $opd = User::where('email', 'opd.bkd@spbe.test')->first();
        $pegawai = User::where('email', 'verifikasi@spbe.test')->first();
        Devices::create($opd, 'HP');
        Devices::create($pegawai, 'HP');
        $this->as('adminweb@spbe.test');
        $this->post("/admin/pengguna/{$pegawai->id}/keluarkan")->assertForbidden();
        $this->post("/admin/pengguna/{$opd->id}/keluarkan")->assertSessionHas('success');
        $this->assertSame([0, 1], [UserDevice::where('user_id', $opd->id)->count(), UserDevice::where('user_id', $pegawai->id)->count()]);
    }

    public function test_tautan_berkas_isian_rahasia_mengikuti_aturan_rahasia(): void
    {
        $r = $this->submit('SUB');
        Storage::put('uji/rahasia.pdf', 'x');
        $card = CardInstance::where('service_request_id', $r->id)->firstOrFail();
        $a = Attachment::create(['service_request_id' => $r->id, 'card_instance_id' => $card->id, 'component_key' => 'rahasia', 'path' => 'uji/rahasia.pdf', 'original_name' => 'r.pdf', 'uploaded_by' => $r->user_id, 'size' => 1]);
        $comp = ['key' => 'rahasia', 'type' => 'upload', 'label' => 'R'];
        $card->update(['components' => [...$card->components, $comp]]);
        $this->as('pimpinan@spbe.test');
        $this->get("/lampiran/{$a->id}")->assertOk();
        $card->update(['components' => [...array_slice($card->components, 0, -1), $comp + ['secret' => true, 'recipients' => ['INFRA']]]]);
        $this->get("/lampiran/{$a->id}")->assertForbidden();
        $this->as('opd.bkd@spbe.test');
        $this->get("/lampiran/{$a->id}")->assertOk();
    }

    public function test_saringan_tertahan_sama_dengan_pemeriksaan_satu_per_satu(): void
    {
        $lama = $this->submit('SUB');
        $baru = $this->submit('SUB');
        $lama->stages()->update(['updated_at' => now()->subDays(30)]);
        ServiceRequest::whereKey($lama->id)->update(['updated_at' => now()->subDays(30)]);
        $manual = ServiceRequest::with(['service', 'version', 'stages'])->get()->filter(fn ($r) => StageStats::isStalled($r))->pluck('id')->sort()->values()->all();
        $this->assertSame($manual, StageStats::stalled(ServiceRequest::query()->with(['service', 'version', 'stages'])->orderBy('id'))->pluck('id')->values()->all());
        $this->assertContains($lama->id, $manual);
        $this->assertNotContains($baru->id, $manual);
        $this->as('verifikasi@spbe.test');
        $this->get('/permohonan?status=tertahan')->assertInertia(fn ($p) => $p->where('requests.data', fn ($d) => collect($d)->pluck('id')->contains($lama->id) && ! collect($d)->pluck('id')->contains($baru->id)));
    }
}
