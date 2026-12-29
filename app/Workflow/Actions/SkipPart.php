<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\PartResolved;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Koordinator melewati satu bagian untuk permohonan ini (mis. tidak diperlukan), wajib beralasan. Hak koordinator diperiksa di controller. */
class SkipPart
{
    public function __construct(private StageGuard $guard, private CompletePart $parts) {}

    public function handle(RequestStage $s, string $partKey, string $reason): void
    {
        DB::transaction(function () use ($s, $partKey, $reason) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s, 'Langkah ini belum dimulai.');
            $part = $s->parts()->where('part_key', $partKey)->lockForUpdate()->first() ?? $this->guard->fail('part', 'Bagian tidak dikenal.');
            if (! $part->isPending()) {
                $this->guard->fail('part', 'Bagian ini sudah diselesaikan atau dilewati.');
            }
            $part->update(['status' => 'skipped', 'skip_reason' => $reason, 'completed_by' => auth()->id(), 'completed_at' => now(), 'draft' => null]);
            Activity::log($r, 'part_skipped', "Bagian \"{$part->name}\" pada \"{$s->name}\" dilewati: {$reason}", true);
            PartResolved::dispatch($r, $s, $part, true);
            $this->parts->finishIfAllResolved($s);
        });
    }
}
