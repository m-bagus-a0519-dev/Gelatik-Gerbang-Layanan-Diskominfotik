<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\CardShown;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\CardService;
use App\Workflow\RequestStatusResolver;
use App\Workflow\StageGuard;
use App\Workflow\StageParts;
use App\Workflow\StartCards;
use Illuminate\Support\Facades\DB;

/** Admin tim mulai mengerjakan tahap; kartu paket "saat tahap mulai" langsung tampil ke OPD. */
class AcceptStage
{
    public function __construct(private StageGuard $guard, private CardService $cards, private RequestStatusResolver $status, private StartCards $startCards) {}

    public function handle(RequestStage $s): void
    {
        DB::transaction(function () use ($s) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->status($s, ['ready'], 'Langkah ini belum siap atau sudah dikerjakan.');

            // Yang menekan "Mulai kerjakan" menjadi penanggung jawab tahap (bisa dialihkan ke anggota lain).
            $by = auth()->user();
            $s->update(['status' => 'in_progress', 'started_at' => now(), 'assignee_id' => $by?->id]);
            Activity::log($r, 'stage_started', ($by ? "{$by->name} ({$s->team->name})" : $s->team->name)." mulai mengerjakan \"{$s->name}\".");
            StageParts::ensure($s, $r);
            foreach ($this->cards->packageCards($s, 'stage_start') as $card) {
                $ci = $this->cards->instantiate($r, $s, $card);
                Activity::log($r, 'card_shown', "Formulir \"{$card->title}\" dari {$s->team->name} ditampilkan ke OPD.");
                CardShown::dispatch($r, $s, $ci);
            }
            $this->startCards->show($s);
            $this->cards->syncWaitingOpd($s);
            $this->status->sync($r);
        });
    }
}
