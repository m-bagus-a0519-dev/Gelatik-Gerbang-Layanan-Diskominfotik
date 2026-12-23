<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Tim mengembalikan masalah ke tahap sebelumnya untuk ditinjau ulang. */
class ReviewRequested
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $from, public RequestStage $target, public string $note) {}
}
