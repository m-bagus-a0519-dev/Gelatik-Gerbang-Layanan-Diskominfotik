<?php

namespace App\Events\Workflow;

use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Kartu atau pesan teknis ($isMessage) ditampilkan ke OPD. */
class CardShown
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request, public RequestStage $stage, public CardInstance $card, public bool $isMessage = false) {}
}
