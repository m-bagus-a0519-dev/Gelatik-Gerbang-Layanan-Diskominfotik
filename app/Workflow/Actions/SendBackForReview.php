<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\ReviewRequested;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Tim mengembalikan masalah ke tahap yang menjadi syaratnya. Bila tujuannya Verifikasi berkas,
 * berkas kembali ke OPD; selain itu tahap tujuan berstatus "ditinjau ulang".
 */
class SendBackForReview
{
    public function __construct(private StageGuard $guard, private StageScheduler $scheduler, private ReturnToOpd $returnToOpd) {}

    public function handle(RequestStage $s, string $targetKey, string $note): void
    {
        DB::transaction(function () use ($s, $targetKey, $note) {
            $r = $this->guard->lock($s);
            $this->guard->started($s, 'Mulai kerjakan tahap ini sebelum mengembalikan ke tahap sebelumnya.');
            if ($s->notice === 'menunggu_tinjauan') {
                $this->guard->fail('stage', 'Langkah ini masih menunggu jawaban tinjauan ulang.');
            }
            $target = RequestStage::where('service_request_id', $r->id)->where('stage_key', $targetKey)->first();
            if (! $target || ! in_array($targetKey, $this->scheduler->ancestors($r, $s), true)
                || ! in_array($target->status, ['done', 'in_progress', 'waiting_opd'], true)) {
                $this->guard->fail('target', 'Hanya bisa mengembalikan ke langkah sebelumnya.');
            }

            if ($target->type === 'verification') {
                $s->update(['notice' => null]);
                if ($target->status === 'done') {
                    $target->update(['status' => 'in_progress']);
                }
                $this->returnToOpd->handle($target, "Dikembalikan oleh {$s->team->name}: {$note}");

                return;
            }
            $target->update(['status_before_review' => $target->status, 'status' => 'review', 'review_by_stage_id' => $s->id, 'review_note' => $note]);
            $s->update(['notice' => 'menunggu_tinjauan']);
            Activity::log($r, 'sent_back', "{$s->team->name} mengembalikan masalah ke \"{$target->name}\" untuk ditinjau ulang: {$note}", true);
            ReviewRequested::dispatch($r, $s, $target, $note);
        });
    }
}
