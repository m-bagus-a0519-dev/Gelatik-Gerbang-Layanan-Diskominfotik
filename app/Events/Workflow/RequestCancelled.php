<?php

namespace App\Events\Workflow;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Permohonan dibatalkan. $teamIds = tim yang tugasnya dihentikan (selain Tim Verifikasi). */
class RequestCancelled
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public string $reason, public array $teamIds) {}
}
