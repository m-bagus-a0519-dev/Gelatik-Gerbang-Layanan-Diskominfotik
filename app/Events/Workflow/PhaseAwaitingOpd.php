<?php

namespace App\Events\Workflow;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Fase berikutnya menunggu OPD membukanya lewat kartu pembuka. */
class PhaseAwaitingOpd
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public array $phase) {}
}
