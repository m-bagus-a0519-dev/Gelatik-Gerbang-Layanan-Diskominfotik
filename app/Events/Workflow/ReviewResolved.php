<?php

namespace App\Events\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Tim yang dimintai tinjauan ulang memberi jawaban (tidak valid / diperbaiki). */
class ReviewResolved
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $target, public ?RequestStage $from, public string $label, public string $note) {}
}
