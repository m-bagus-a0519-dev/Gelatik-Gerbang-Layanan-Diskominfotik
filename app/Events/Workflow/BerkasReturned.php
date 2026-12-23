<?php

namespace App\Events\Workflow;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

/** Berkas dikembalikan ke OPD. $runningStages = tahap tim yang sedang berjalan paralel dan perlu diberi tahu. */
class BerkasReturned
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public string $note, public Collection $runningStages) {}
}
