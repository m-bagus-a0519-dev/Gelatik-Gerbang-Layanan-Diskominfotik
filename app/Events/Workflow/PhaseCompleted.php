<?php

namespace App\Events\Workflow;

use App\Models\Result;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Konsolidasi fase selesai dan hasil resmi dikirim. Memicu aksi otomatis fase. */
class PhaseCompleted
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public string $phaseKey, public Result $result) {}
}
