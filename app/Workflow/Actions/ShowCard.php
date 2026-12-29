<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\CardShown;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Workflow\CardService;
use App\Workflow\Definition;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Admin tim memunculkan kartu dari paket tahapnya ke OPD, dengan pesan teknis opsional. */
class ShowCard
{
    public function __construct(private StageGuard $guard, private CardService $cards) {}

    public function handle(RequestStage $s, int $cardId, ?string $message): CardInstance
    {
        return DB::transaction(function () use ($s, $cardId, $message) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s);
            // Hanya kartu paket tahap ini, menurut salinan paket versi layanan permohonan.
            $card = $s->package ? Definition::of($r->version)->packages()->card($s->package->code, $cardId) : null;
            if (! $card) {
                $this->guard->fail('card_id', 'Formulir ini bukan milik tugas langkah ini.');
            }

            $ci = $this->cards->instantiate($r, $s, $card, ['message' => $message]);
            Activity::log($r, 'card_shown', "Formulir \"{$card->title}\" dari {$s->team->name} ditampilkan ke OPD.");
            $this->cards->syncWaitingOpd($s);
            CardShown::dispatch($r, $s, $ci);

            return $ci;
        });
    }
}
