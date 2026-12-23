<?php

namespace App\Events\Workflow;

use App\Models\CardInstance;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** OPD merespons sebuah kartu. */
class CardResponded
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public CardInstance $card) {}
}
