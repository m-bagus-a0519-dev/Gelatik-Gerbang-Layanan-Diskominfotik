<?php

namespace App\Listeners;

use App\Events\Workflow\StageBecameReady;
use App\Workflow\Actions\CloseByTeam;
use App\Workflow\WorkflowEngine;

/** Konsolidasi fase berpenutupan tim langsung dijalankan sistem begitu siap (Fitur baris 46). */
class CloseByTeamWhenReady
{
    public function handle(StageBecameReady $e): void
    {
        if (CloseByTeam::applies($e->stage)) {
            app(WorkflowEngine::class)->closeByTeam($e->stage->fresh());
        }
    }
}
