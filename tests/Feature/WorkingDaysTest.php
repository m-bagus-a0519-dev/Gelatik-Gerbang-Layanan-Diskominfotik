<?php

namespace Tests\Feature;

use App\Models\RequestStage;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Support\StageStats;
use App\Support\WorkingDays;
use App\Workflow\StallNotices;
use Illuminate\Support\Carbon;
use Tests\Feature\Workflow\WorkflowTestCase;

/** Hari kerja, batas tertahan, dan kabar ke pengawas (docs/14 §4 dan §8). */
class WorkingDaysTest extends WorkflowTestCase
{
    private function wib(string $t): Carbon
    {
        return Carbon::parse($t, 'Asia/Jakarta');
    }

    public function test_akhir_pekan_dan_hari_libur_tidak_dihitung(): void
    {
        // Jumat 09.00 sampai Senin 09.00 = 15 jam Jumat + 9 jam Senin.
        $this->assertSame(86400, WorkingDays::seconds($this->wib('2026-12-18 09:00'), $this->wib('2026-12-21 09:00')));
        $this->assertSame(0, WorkingDays::seconds($this->wib('2026-12-19 08:00'), $this->wib('2026-12-20 20:00')));
        SiteSetting::putMany(['hari_libur' => '2026-12-25']);
        $this->assertSame(0, WorkingDays::seconds($this->wib('2026-12-25 00:00'), $this->wib('2026-12-28 00:00')));

        $this->travelTo($this->wib('2026-12-28 10:00'));
        $this->assertTrue(WorkingDays::ago(1)->eq($this->wib('2026-12-24 10:00')));
        $this->travelTo($this->wib('2026-12-28 00:00'));
        $this->assertTrue(WorkingDays::ago(1)->eq($this->wib('2026-12-24 00:00')));
    }

    public function test_batas_tertahan_per_layanan_dan_kabar_ke_pengawas_sekali(): void
    {
        $this->travelTo($this->wib('2026-12-14 09:00')); // Senin
        $r = $this->submit('SUB');
        $stage = $r->stages()->where('type', 'verification')->firstOrFail();
        $chief = $this->as('pimpinan@spbe.test');
        auth()->logout();

        $this->travelTo($this->wib('2026-12-17 08:00'));
        $this->assertFalse(StageStats::isStalled($r->fresh(['stages', 'version', 'service'])));
        $this->travelTo($this->wib('2026-12-17 10:00'));
        $this->assertTrue(StageStats::isStalled($r->fresh(['stages', 'version', 'service'])));

        // Batas khusus layanan berlaku tanpa menerbitkan ulang.
        Service::whereKey($r->service_id)->update(['stall_days' => 5]);
        $this->assertFalse(StageStats::isStalled($r->fresh(['stages', 'version', 'service'])));
        $this->travelTo($this->wib('2026-12-21 10:00'));

        $before = $stage->fresh()->updated_at;
        StallNotices::run();
        StallNotices::run();
        $this->assertSame(1, $chief->notifications()->get()->where('data.title', "{$r->ticket_no} · Permohonan tertahan")->count());
        $this->assertTrue($stage->fresh()->updated_at->eq($before));
        $this->assertNotNull(RequestStage::find($stage->id)->stall_notified_at);
    }

    public function test_hanya_superadmin_mengatur_hari_kerja(): void
    {
        $this->as('adminweb@spbe.test');
        $this->put('/admin/hari-kerja', ['stalled_days' => 5, 'holidays' => []])->assertForbidden();
        $this->as('superadmin@spbe.test');
        $this->put('/admin/hari-kerja', ['stalled_days' => 5, 'holidays' => ['besok']])->assertSessionHasErrors('holidays.0');
        $this->put('/admin/hari-kerja', ['stalled_days' => 5, 'holidays' => ['2027-01-01', '2026-12-25']])->assertSessionHasNoErrors();
        $this->assertSame(5, StageStats::defaultStallDays());
        $this->assertSame(['2026-12-25', '2027-01-01'], WorkingDays::holidays());
    }
}
