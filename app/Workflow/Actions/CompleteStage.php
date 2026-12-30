<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\CardShown;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\CardService;
use App\Workflow\Handover;
use App\Workflow\StageGuard;
use App\Workflow\StageOutputs;
use App\Workflow\StageParts;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Anggota tim menyelesaikan tahap dengan catatan serah terima (internal) dan keluaran paketnya (berkas atau tautan,
 * wajib bila ditandai wajib). Kartu paket "saat selesai" dikirim ke OPD dengan status berhasil/perubahan/masalah.
 * Tahap berikutnya dimajukan penjadwal.
 */
class CompleteStage
{
    public const INFO_STATUSES = ['berhasil', 'perubahan', 'masalah'];

    public function __construct(private StageGuard $guard, private CardService $cards, private StageScheduler $scheduler, private StageOutputs $outputs, private Handover $handover) {}

    public function handle(RequestStage $s, ?string $note, string $infoStatus, ?string $infoMessage, array $outputs = [], bool $viaParts = false): void
    {
        DB::transaction(function () use ($s, $note, $infoStatus, $infoMessage, $outputs, $viaParts) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s, 'Langkah ini belum dikerjakan.');
            if (! $viaParts && $s->hasParts()) {
                $this->guard->fail('stage', 'Tugas ini dibagi ke sub-tim. Selesaikan bagian-bagiannya; tugas selesai otomatis bila semua bagian selesai.');
            }
            $this->guard->noOpenRequestCards($s);
            if (! in_array($infoStatus, self::INFO_STATUSES, true)) {
                $this->guard->fail('info_status', 'Status informasi tidak dikenal.');
            }

            $this->outputs->store($r, $s, $outputs);
            if (! $viaParts) {
                $this->handover->ensureSent($r, $s, $note);
            }
            $s->update(['status' => 'done', 'completed_at' => now(), 'handover_note' => $note, 'notice' => null, 'draft' => null]);
            foreach ($this->cards->packageCards($s, 'complete') as $card) {
                $ci = $this->cards->instantiate($r, $s, $card, ['info_status' => $infoStatus, 'message' => $infoMessage]);
                CardShown::dispatch($r, $s, $ci);
            }
            Activity::log($r, 'stage_done', "{$s->team->name} menyelesaikan \"{$s->name}\"".($viaParts ? ' (semua bagian selesai)' : StageParts::byNote($s, null)).'.');
            if ($note) {
                Activity::log($r, 'handover', "Catatan serah terima {$s->team->name}: {$note}", true);
            }
            $this->scheduler->advance($r);
        });
    }
}
