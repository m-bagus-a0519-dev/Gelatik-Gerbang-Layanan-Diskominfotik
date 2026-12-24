<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\ClarificationRequested;
use App\Events\Workflow\ReviewResolved;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\CardService;
use App\Workflow\StageGuard;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Jawaban tim yang dimintai tinjauan ulang: invalid (masalah tidak valid), fixed (diperbaiki sendiri),
 * atau need_opd (minta klarifikasi OPD lewat kartu sistem; setelah dijawab, tahap kembali "ditinjau ulang").
 */
class ResolveReview
{
    public const DECISIONS = ['invalid' => 'masalah tidak valid', 'fixed' => 'sudah diperbaiki', 'need_opd' => 'perlu data dari OPD'];

    public function __construct(private StageGuard $guard, private CardService $cards, private StageScheduler $scheduler) {}

    public function handle(RequestStage $target, string $decision, string $note): void
    {
        DB::transaction(function () use ($target, $decision, $note) {
            $r = $this->guard->lock($target);
            $this->guard->status($target, ['review'], 'Langkah ini tidak sedang ditinjau ulang.');
            if (! isset(self::DECISIONS[$decision])) {
                $this->guard->fail('decision', 'Keputusan tidak dikenal.');
            }

            if ($decision === 'need_opd') {
                CardService::setStatus($target, 'waiting_opd');
                $this->cards->system($r, $target, 'tanya_opd', ['stage' => $target->name], ['message' => $note]);
                Activity::log($r, 'review_need_opd', "{$target->team->name} meminta klarifikasi OPD: {$note}");
                ClarificationRequested::dispatch($r, $target, $note);

                return;
            }
            $from = RequestStage::find($target->review_by_stage_id);
            $target->update(['status' => $target->status_before_review ?: 'done', 'review_by_stage_id' => null, 'review_note' => null, 'status_before_review' => null]);
            $from?->update(['notice' => null]);
            Activity::log($r, 'review_resolved', "{$target->team->name} menjawab tinjauan ulang (".self::DECISIONS[$decision]."): {$note}", true);
            ReviewResolved::dispatch($r, $target, $from, self::DECISIONS[$decision], $note);
            $this->scheduler->advance($r);
        });
    }
}
