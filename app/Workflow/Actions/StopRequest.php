<?php

namespace App\Workflow\Actions;

use App\Models\CardInstance;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\ServiceRequest;

/** Menutup permohonan (ditolak/dibatalkan): hentikan tahap dan fase yang belum selesai, tutup kartu terbuka. */
class StopRequest
{
    public function handle(ServiceRequest $r, string $status): void
    {
        RequestStage::where('service_request_id', $r->id)->whereNotIn('status', ['done', 'skipped'])->update(['status' => 'stopped', 'notice' => null]);
        RequestPhase::where('service_request_id', $r->id)->where('status', '!=', 'done')->update(['status' => 'stopped']);
        CardInstance::where('service_request_id', $r->id)->where('status', 'open')->update(['status' => 'closed']);
        $r->update(['status' => $status, 'completed_at' => now()]);
    }
}
