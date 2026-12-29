<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\RequestItem;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Tim memutuskan satu item pilihan OPD (disetujui/ditolak) pada tahap pemilik item. */
class DecideItem
{
    public const DECISIONS = ['approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    public function __construct(private StageGuard $guard) {}

    public function handle(RequestItem $item, RequestStage $s, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($item, $s, $decision, $note) {
            $r = $this->guard->lock($s);
            if (! isset(self::DECISIONS[$decision]) || $item->stage_key !== $s->stage_key || $item->service_request_id !== $r->id) {
                $this->guard->fail('decision', 'Keputusan tidak valid.');
            }
            $this->guard->started($s, 'Mulai kerjakan langkah ini sebelum memutuskan item.');
            $item->update(['decision' => $decision, 'decision_note' => $note]);
            Activity::log($r, 'item_decided', self::DECISIONS[$decision].": {$item->packageItem->name}".($note ? " — {$note}" : '').'.');
        });
    }
}
