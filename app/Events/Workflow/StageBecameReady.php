<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Tahap menjadi siap dikerjakan (termasuk tahap masa jeda dan konsolidasi). */
class StageBecameReady
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $stage) {}
}
