<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Workflow\Notifier;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/**
 * Titik tunggu ditutup "tidak dilanjutkan" (Fitur baris 43): permohonan di masa jeda yang fase berikutnya tidak
 * dibuka OPD. Hasil resmi fase sebelumnya tetap berlaku; tahap yang belum berjalan dihentikan.
 */
class CloseNotContinued
{
    public function __construct(private StageGuard $guard) {}

    public function handle(ServiceRequest $r, string $reason): void
    {
        DB::transaction(function () use ($r, $reason) {
            $r = $this->guard->lockRequest($r->id);
            if ($r->status !== 'jeda') {
                $this->guard->fail('request', 'Hanya permohonan yang menunggu OPD membuka bagian berikutnya yang bisa ditutup.');
            }
            RequestStage::where('service_request_id', $r->id)->whereIn('status', ['waiting', 'ready', 'in_progress', 'waiting_opd', 'review'])->update(['status' => 'stopped']);
            CardInstance::where('service_request_id', $r->id)->where('status', 'open')->update(['status' => 'closed', 'close_reason' => $reason]);
            RequestPhase::where('service_request_id', $r->id)->where('status', 'waiting_opd')->update(['status' => 'stopped']);
            $r->update(['status' => 'tidak_dilanjutkan', 'completed_at' => now()]);
            Activity::log($r, 'not_continued', "Permohonan ditutup: bagian berikutnya tidak dilanjutkan. Alasan: {$reason}");
            Notifier::opd($r, 'Permohonan ditutup', "Bagian berikutnya tidak dilanjutkan. Hasil resmi sebelumnya tetap berlaku. Alasan: {$reason}");
        });
    }
}
