<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\RequestRejected;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Tim Verifikasi menolak permohonan yang tidak memenuhi syarat. Semua tahap dihentikan. */
class RejectRequest
{
    public function __construct(private StageGuard $guard, private StopRequest $stop) {}

    public function handle(RequestStage $ver, string $reason, bool $invalidIdentity = false): void
    {
        DB::transaction(function () use ($ver, $reason, $invalidIdentity) {
            $r = $this->guard->lock($ver);
            $this->guard->type($ver, 'verification');
            $this->guard->status($ver, ['ready', 'in_progress', 'waiting_opd'], 'Berkas tidak sedang diverifikasi.');
            $this->stop->handle($r, 'ditolak');
            Activity::log($r, 'rejected', "Permohonan ditolak: {$reason}");
            RequestRejected::dispatch($r, $reason, $invalidIdentity);
        });
    }
}
