<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Opd;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Pemberitahuan kegiatan atas inisiatif dinas: siapa boleh mengirim, siapa melihat, konfirmasi OPD, pembatalan, sakelar. */
class AnnouncementTest extends TestCase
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

    private function opd(string $email): int
    {
        return $this->u($email)->opd_id;
    }

    private function send(string $from = 'uji.keamanan@spbe.test', array $extra = []): Announcement
    {
        $this->actingAs($this->u($from))->post('/pemberitahuan', $extra + [
            'kind' => 'pemeriksaan', 'title' => 'Pemindaian kerentanan situs',
            'body' => 'Tim akan memindai situs OPD. Mohon tidak melakukan pembaruan selama pemindaian.',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addDay()->toDateString(), 'needs_ack' => true,
            'opd_ids' => [$this->opd('opd.bkd@spbe.test'), $this->opd('opd.dinkes@spbe.test')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Announcement::latest('id')->firstOrFail();
    }

    public function test_tim_mengirim_dan_opd_tujuan_menerima_notifikasi(): void
    {
        $before = fn ($e) => $this->u($e)->notifications()->where('data', 'like', '%Pemberitahuan:%')->count();
        $a = $this->send();
        $this->assertSame($this->u('uji.keamanan@spbe.test')->primaryTeam()->id, $a->team_id);
        $this->assertCount(2, $a->opds);
        $this->assertSame(1, $before('opd.bkd@spbe.test'));
        $this->assertSame(0, $before('opd.bappeda@spbe.test'));
        $this->assertTrue(Activity::where('action', 'announcement')->exists());
    }

    public function test_opd_lain_tidak_bisa_melihat_dan_opd_tidak_bisa_mengirim(): void
    {
        $a = $this->send();
        $this->actingAs($this->u('opd.bappeda@spbe.test'))->get("/pemberitahuan/{$a->id}")->assertForbidden();
        $this->actingAs($this->u('opd.bappeda@spbe.test'))->get('/pemberitahuan')
            ->assertInertia(fn (Assert $p) => $p->where('items.total', 0)->where('canSend', false));
        $this->actingAs($this->u('opd.bkd@spbe.test'))->post('/pemberitahuan', [
            'kind' => 'informasi', 'title' => 'x', 'body' => 'y', 'all_opds' => true,
        ])->assertForbidden();
        $this->actingAs($this->u('pimpinan@spbe.test'))->post('/pemberitahuan', [
            'kind' => 'informasi', 'title' => 'x', 'body' => 'y', 'all_opds' => true,
        ])->assertForbidden();
    }

    public function test_opd_tidak_melihat_opd_lain_atau_nama_pembuat(): void
    {
        $a = $this->send();
        $this->actingAs($this->u('opd.bkd@spbe.test'))->get("/pemberitahuan/{$a->id}")
            ->assertInertia(fn (Assert $p) => $p->component('Announcements/Show')
                ->where('item.targets', [])
                ->where('item.created_by', null)
                ->where('item.target_count', null)
                ->where('item.can_ack', true));
    }

    public function test_opd_konfirmasi_terlihat_oleh_tim_pengirim(): void
    {
        $a = $this->send();
        $this->actingAs($this->u('opd.bkd@spbe.test'))->post("/pemberitahuan/{$a->id}/terima")->assertRedirect();
        $this->actingAs($this->u('opd.bkd@spbe.test'))->post("/pemberitahuan/{$a->id}/terima"); // dua kali tetap satu catatan
        $this->assertSame(1, Activity::where('action', 'announcement_ack')->count());

        $this->actingAs($this->u('uji.keamanan@spbe.test'))->get("/pemberitahuan/{$a->id}")
            ->assertInertia(fn (Assert $p) => $p->where('item.ack_count', 1)->where('item.target_count', 2)
                ->where('item.targets', fn ($t) => collect($t)->firstWhere('name', 'Badan Kepegawaian Daerah')['acknowledged_by'] === 'Siti Rahmawati'));
    }

    public function test_pembatalan_hanya_oleh_tim_pengirim_atau_superadmin(): void
    {
        $a = $this->send();
        $this->actingAs($this->u('pse@spbe.test'))->post("/pemberitahuan/{$a->id}/batalkan", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->u('superadmin@spbe.test'))->post("/pemberitahuan/{$a->id}/batalkan", ['reason' => 'Jadwal diundur'])->assertRedirect();
        $this->assertTrue($a->fresh()->isCancelled());
        $this->assertStringContainsString('superadmin', Activity::where('action', 'announcement_cancel')->value('description'));
        // OPD tidak bisa lagi mengonfirmasi pemberitahuan yang dibatalkan.
        $this->actingAs($this->u('opd.dinkes@spbe.test'))->post("/pemberitahuan/{$a->id}/terima")->assertForbidden();
    }

    public function test_admin_website_mengirim_ke_semua_opd_atas_nama_instansi(): void
    {
        $a = $this->send('adminweb@spbe.test', ['all_opds' => true, 'opd_ids' => [], 'kind' => 'pemeliharaan']);
        $this->assertNull($a->team_id);
        $this->assertSame(Opd::count(), $a->opds()->count());
        $this->actingAs($this->u('opd.bappeda@spbe.test'))->get('/beranda')
            ->assertInertia(fn (Assert $p) => $p->where('announcements.0.sender', config('portal.branding.institution'))
                ->where('announcements.0.pending_ack', true));
    }

    public function test_pemberitahuan_kedaluwarsa_tidak_tampil_di_beranda(): void
    {
        $a = $this->send();
        $a->update(['starts_on' => '2020-01-01', 'ends_on' => '2020-01-02']);
        $this->actingAs($this->u('opd.bkd@spbe.test'))->get('/beranda')
            ->assertInertia(fn (Assert $p) => $p->where('announcements', [])
                ->where('auth.nav', fn ($nav) => collect($nav)->contains('key', 'pemberitahuan')));
    }

    public function test_validasi_wajib_pilih_opd(): void
    {
        $this->actingAs($this->u('sandi@spbe.test'))->post('/pemberitahuan', [
            'kind' => 'informasi', 'title' => 'Tes', 'body' => 'Isi', 'opd_ids' => [],
        ])->assertSessionHasErrors('opd_ids');
    }
}
