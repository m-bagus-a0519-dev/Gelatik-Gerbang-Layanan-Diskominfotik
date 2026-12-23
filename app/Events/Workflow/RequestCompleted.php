<?php

namespace App\Events\Workflow;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Fase terakhir selesai: permohonan berstatus "selesai". */
class RequestCompleted
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request) {}
}
