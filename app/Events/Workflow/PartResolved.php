<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StagePart;
use Illuminate\Foundation\Events\Dispatchable;

/** Satu bagian sub-tim selesai atau dilewati koordinator (`skipped`). */
class PartResolved
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $stage, public StagePart $part, public bool $skipped) {}
}
