<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Koordinator tim pemilik langkah melewati langkah opsional (docs/09 poin 3), wajib beralasan.
 * Hak koordinator diperiksa di controller; langkah berikutnya langsung dijadwalkan otomatis.
 */
class SkipStage
{
    public function __construct(private StageGuard $guard, private StageScheduler $scheduler) {}

    public function handle(RequestStage $s, string $reason): void
    {
        DB::transaction(function () use ($s, $reason) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            if (! $s->optional) {
                $this->guard->fail('stage', 'Hanya langkah opsional yang dapat dilewati.');
            }
            $this->guard->status($s, ['waiting', 'ready', 'in_progress', 'waiting_opd'], 'Langkah ini tidak dapat dilewati pada status sekarang.');

            CardInstance::where('request_stage_id', $s->id)
                ->where('status', 'open')
                ->update(['status' => 'closed', 'close_reason' => 'Langkah dilewati: '.$reason, 'closed_at' => now(), 'closed_by' => auth()->id()]);

            $s->update([
                'status' => 'skipped',
                'selected' => false,
                'handover_note' => $reason,
                'completed_at' => now(),
            ]);

            $by = auth()->user();
            $who = $by ? $by->name : 'koordinator';
            Activity::log($r, 'stage_skipped', "Langkah opsional \"{$s->name}\" dilewati oleh {$who}: {$reason}", true);
            $this->scheduler->advance($r);
        });
    }
}
