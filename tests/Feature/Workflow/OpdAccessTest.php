<?php

namespace Tests\Feature\Workflow;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\CardInstance;
use App\Models\Opd;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Access;
use App\Support\FeaturedServices;
use App\Support\OpdAccounts;
use App\Workflow\Notifier;
use App\Workflow\ServiceCards;
use Inertia\Testing\AssertableInertia as Assert;

/** Akses akun OPD: pemohon dan Admin OPD saja yang menangani permohonan (docs/18 bagian A). */
class OpdAccessTest extends WorkflowTestCase
{
    private User $admin;

    private User $rekan;

    private User $pemohon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = $this->u('opd.dinkes');       // Admin OPD
        $this->pemohon = $this->u('opd.dinkes2');    // belum terverifikasi
        $this->rekan = $this->account('rekan', $this->admin->opd_id);
    }

    private function u(string $name): User
    {
        return User::where('email', "{$name}@spbe.test")->firstOrFail();
    }

    private function account(string $name, int $opdId): User
    {
        return User::create(['name' => ucfirst($name), 'email' => "{$name}@spbe.test", 'role' => 'opd', 'opd_id' => $opdId, 'password' => 'password', 'email_verified_at' => now()])->fresh();
    }

    public function test_hanya_pemohon_dan_admin_opd_yang_melihat_mengunduh_dan_bertindak(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $file = Attachment::where('service_request_id', $r->id)->first();
        $card = CardInstance::create(['service_request_id' => $r->id, 'kind' => 'request', 'status' => 'open', 'title' => 'Uji', 'purpose' => 'card', 'components' => []]);
        $lainOpd = $this->u('opd.bkd');

        foreach ([$this->rekan, $lainOpd] as $u) {
            $this->actingAs($u)->get("/permohonan/{$r->id}")->assertForbidden();
            $this->actingAs($u)->get("/permohonan/{$r->id}/ekspor")->assertForbidden();
            $this->actingAs($u)->post("/permohonan/{$r->id}/batalkan", ['reason' => 'x'])->assertForbidden();
            $this->actingAs($u)->post("/kartu/{$card->id}/respons", ["values" => []])->assertForbidden();
            if ($file) {
                $this->actingAs($u)->get("/lampiran/{$file->id}")->assertForbidden();
            }
            $this->assertFalse(ServiceRequest::visibleTo($u)->whereKey($r->id)->exists());
        }
        foreach ([$this->pemohon, $this->admin] as $u) {
            $this->actingAs($u)->get("/permohonan/{$r->id}")->assertOk();
            $this->assertTrue(Access::isOpdOf($u, $r));
        }
        // Admin OPD bertindak atas permohonan rekan.
        $this->actingAs($this->admin)->post("/permohonan/{$r->id}/batalkan", ['reason' => 'Tidak jadi'])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', $r->fresh()->status);
    }

    public function test_aturan_kueri_dan_aturan_objek_selalu_sama(): void
    {
        $this->submit('SUB', 'opd.dinkes2@spbe.test');
        foreach (User::where('role', 'opd')->get() as $u) {
            foreach (ServiceRequest::all() as $r) {
                $this->assertSame(OpdAccounts::handles($u, $r), Access::canView($u, $r), "{$u->email} pada {$r->title}");
            }
        }
    }

    public function test_data_rahasia_tertutup_bagi_rekan_satu_opd(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test')->fresh(['stages.team']);
        $comp = ['key' => 'x', 'secret' => true];
        $this->assertTrue(ServiceCards::canSeeSecret($this->pemohon, $comp, $r));
        $this->assertTrue(ServiceCards::canSeeSecret($this->admin, $comp, $r));
        $this->assertFalse(ServiceCards::canSeeSecret($this->rekan, $comp, $r));
    }

    public function test_pemohon_yang_pindah_opd_kehilangan_permohonan_lama_dan_penunjukan_admin(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->pemohon->update(['is_opd_admin' => true]);
        $bkd = $this->u('opd.bkd')->opd_id;
        $this->actingAs($this->u('adminweb'))->put("/admin/pengguna/{$this->pemohon->id}", ['name' => 'Nurul Aini', 'email' => $this->pemohon->email, 'role' => 'opd', 'opd_id' => $bkd, 'is_active' => true])->assertSessionHasNoErrors();
        $u = $this->pemohon->fresh();
        $this->assertFalse($u->is_opd_admin);
        $this->actingAs($u)->get("/permohonan/{$r->id}")->assertForbidden();
        $this->actingAs($this->admin)->get("/permohonan/{$r->id}")->assertOk();
        $this->assertSame([$this->admin->id], OpdAccounts::recipients($r)->pluck('id')->all());
    }

    public function test_kabar_permohonan_hanya_ke_pemohon_dan_admin_opd(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->as('verifikasi@spbe.test');
        $n = fn (User $u) => $u->notifications()->count();
        $before = [$n($this->pemohon), $n($this->admin), $n($this->rekan)];
        Notifier::opd($r, 'Judul', 'Isi');
        $this->assertSame([$before[0] + 1, $before[1] + 1, $before[2]], [$n($this->pemohon), $n($this->admin), $n($this->rekan)]);
    }

    public function test_terakhir_diajukan_mengikuti_akun_bukan_opd(): void
    {
        $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->assertSame('SUB', FeaturedServices::lastRequestedBy($this->pemohon)['code']);
        $this->assertNull(FeaturedServices::lastRequestedBy($this->rekan));
    }

    public function test_pemberitahuan_dinas_hanya_untuk_akun_terverifikasi(): void
    {
        $a = Announcement::create(['created_by' => $this->u('adminweb')->id, 'kind' => 'informasi', 'title' => 'Uji', 'body' => 'x', 'needs_ack' => true]);
        $a->opds()->attach($this->admin->opd_id);
        $this->actingAs($this->pemohon)->get("/pemberitahuan/{$a->id}")->assertForbidden();
        $this->actingAs($this->pemohon)->post("/pemberitahuan/{$a->id}/terima")->assertForbidden();
        $this->assertNotContains('pemberitahuan', array_column(Access::nav($this->pemohon), 'key'));
        OpdAccounts::verify($this->pemohon, 'admin');
        $this->actingAs($this->pemohon->fresh())->get("/pemberitahuan/{$a->id}")->assertOk();
        $this->actingAs($this->pemohon->fresh())->post("/pemberitahuan/{$a->id}/terima")->assertSessionHasNoErrors();
    }

    public function test_permohonan_selesai_memverifikasi_pemohon_tetapi_tidak_menjadikannya_admin(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->assertNull($this->pemohon->fresh()->verified_at);
        $this->finish($r);
        $this->assertSame('selesai', $r->fresh()->status);
        $u = $this->pemohon->fresh();
        $this->assertNotNull($u->verified_at);
        $this->assertSame('request', $u->verified_via);
        $this->assertFalse($u->is_opd_admin);
        $this->assertStringContainsString($r->fresh()->ticket_no, Activity::where('action', 'user_verified')->value('description'));
    }

    public function test_permohonan_ditolak_atau_dibatalkan_tidak_memverifikasi(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->as('verifikasi@spbe.test');
        $this->e->reject($r->stages()->where('type', 'verification')->first(), 'Tidak sesuai');
        $r2 = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $this->e->cancel($r2, 'Batal');
        $this->assertNull($this->pemohon->fresh()->verified_at);
    }

    public function test_admin_website_memverifikasi_menunjuk_dan_mencabut_admin_opd(): void
    {
        $web = $this->u('adminweb');
        $this->actingAs($web)->post("/admin/pengguna/{$this->rekan->id}/verifikasi")->assertSessionHasNoErrors();
        $this->assertSame('admin', $this->rekan->fresh()->verified_via);
        $this->actingAs($web)->put("/admin/pengguna/{$this->pemohon->id}/admin-opd", ['value' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->pemohon->fresh()->is_opd_admin);
        $this->assertNotNull($this->pemohon->fresh()->verified_at);
        $this->actingAs($web)->put("/admin/pengguna/{$this->pemohon->id}/admin-opd", ['value' => false])->assertSessionHasNoErrors();
        $this->assertFalse($this->pemohon->fresh()->is_opd_admin);

        // Bukan pengelola, atau sasarannya bukan akun OPD.
        $this->actingAs($this->admin)->put("/admin/pengguna/{$this->rekan->id}/admin-opd", ['value' => true])->assertForbidden();
        $this->actingAs($this->u('verifikasi'))->post("/admin/pengguna/{$this->rekan->id}/verifikasi")->assertForbidden();
        $this->actingAs($web)->put("/admin/pengguna/{$this->u('verifikasi')->id}/admin-opd", ['value' => true])->assertNotFound();
    }

    public function test_admin_opd_bisa_menyaring_yang_ia_ajukan_sendiri(): void
    {
        $r = $this->submit('SUB', 'opd.dinkes2@spbe.test');
        $ids = fn (string $url) => collect($this->actingAs($this->admin)->get($url)->viewData('page')['props']['requests']['data'])->pluck('id');
        $this->assertContains($r->id, $ids('/permohonan'));
        $this->assertNotContains($r->id, $ids('/permohonan?pemohon=saya'));
        $this->actingAs($this->u('verifikasi'))->get("/permohonan/{$r->id}")->assertInertia(fn (Assert $p) => $p->where('request.applicant_level.key', 'unverified'));
    }

    /** Selesaikan semua langkah layanan satu fase. */
    private function finish(ServiceRequest $r): void
    {
        $this->as('superadmin@spbe.test');
        for ($i = 0; $i < 30 && ! $r->fresh()->isClosed(); $i++) {
            foreach ($r->stages()->whereIn('status', ['ready', 'in_progress'])->get() as $s) {
                match (true) {
                    $s->type === 'verification' => $this->e->verify($s, [], null),
                    $s->type === 'consolidation' => $this->e->consolidate($s, 'Hasil', null, 'https://contoh.go.id/hasil', null),
                    $s->status === 'ready' => $this->e->accept($s),
                    default => $this->e->complete($s, null, 'berhasil', null, $this->outputs($s)),
                };
            }
        }
    }
}
