<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Tim meminta klarifikasi OPD saat tinjauan ulang. */
class ClarificationRequested
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $target, public string $note) {}
}
