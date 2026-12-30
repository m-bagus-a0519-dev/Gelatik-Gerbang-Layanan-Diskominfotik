<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

/** Berkas dikembalikan ke OPD. $runningStages = tahap tim yang sedang berjalan paralel dan perlu diberi tahu; $by = langkah tim yang mengembalikan, null = Tim Verifikasi. */
class BerkasReturned
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public string $note, public Collection $runningStages, public ?RequestStage $by = null) {}
}
