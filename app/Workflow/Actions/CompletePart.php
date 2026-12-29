<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\PartResolved;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\Handover;
use App\Workflow\StageGuard;
use App\Workflow\StageOutputs;
use App\Workflow\StageParts;
use Illuminate\Support\Facades\DB;

/**
 * Anggota tim atau sub-tim menyelesaikan satu bagian dengan hasil kerjanya. Penunjukan hanya penanda: siapa pun yang berhak
 * atas tahap boleh menyelesaikan, riwayat mencatat penunjukannya. Tugas selesai otomatis bila semua bagian selesai atau dilewati.
 */
class CompletePart
{
    public function __construct(private StageGuard $guard, private StageOutputs $outputs, private CompleteStage $complete, private Handover $handover) {}

    public function handle(RequestStage $s, string $partKey, array $outputs = [], ?string $note = null): void
    {
        DB::transaction(function () use ($s, $partKey, $outputs, $note) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s, 'Mulai kerjakan langkah ini lebih dulu.');
            $part = $s->parts()->where('part_key', $partKey)->lockForUpdate()->first() ?? $this->guard->fail('part', 'Bagian tidak dikenal.');
            if (! $part->isPending()) {
                $this->guard->fail('part', 'Bagian ini sudah diselesaikan atau dilewati.');
            }
            $this->outputs->store($r, $s, $outputs, $part->output_keys ?? []);
            $by = StageParts::byNote($s, $part);
            $part->update(['status' => 'done', 'completed_by' => auth()->id(), 'completed_at' => now(), 'note' => $note, 'draft' => null]);
            // Bagian terakhir menyelesaikan tugas, jadi di sinilah kiriman untuk tim berikutnya diperiksa.
            if (StageParts::allResolved($s)) {
                $this->handover->ensureSent($r, $s, $s->parts()->whereNotNull('note')->value('note'));
            }
            Activity::log($r, 'part_done', "Bagian \"{$part->name}\" ({$part->team->name}) selesai pada \"{$s->name}\"{$by}.");
            PartResolved::dispatch($r, $s, $part, false);
            $this->finishIfAllResolved($s);
        });
    }

    /** Dipakai juga SkipPart: semua bagian selesai atau dilewati → tugas selesai otomatis. */
    public function finishIfAllResolved(RequestStage $s): void
    {
        if (! StageParts::allResolved($s)) {
            return;
        }
        $notes = $s->parts()->whereNotNull('note')->get()->map(fn ($p) => "{$p->name}: {$p->note}")->implode("\n");
        $this->complete->handle($s->fresh(), $notes ?: null, 'berhasil', null, [], true);
    }
}
