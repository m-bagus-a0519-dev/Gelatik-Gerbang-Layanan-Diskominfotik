<?php

namespace App\Events\Workflow;

use App\Models\Result;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Hasil resmi diterbitkan ulang dan menggantikan hasil sebelumnya. */
class ResultReissued
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public Result $result) {}
}
