<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\RequestCancelled;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Pembatalan (antara OPD dan Tim Verifikasi). Semua tugas tim berhenti dan tim terkait diberi tahu. */
class CancelRequest
{
    public function __construct(private StageGuard $guard, private StopRequest $stop) {}

    public function handle(ServiceRequest $r, string $reason): void
    {
        DB::transaction(function () use ($r, $reason) {
            $r = $this->guard->lockRequest($r->id);
            $verId = Team::verification()->id;
            $teamIds = RequestStage::where('service_request_id', $r->id)->whereIn('status', RequestStage::ACTIVE)
                ->pluck('team_id')->unique()->reject(fn ($id) => $id === $verId)->values()->all();
            $this->stop->handle($r, 'dibatalkan');
            Activity::log($r, 'cancelled', "Permohonan dibatalkan: {$reason}");
            RequestCancelled::dispatch($r, $reason, $teamIds);
        });
    }
}
