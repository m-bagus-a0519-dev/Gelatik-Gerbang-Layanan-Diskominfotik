<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\RequestStage;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/**
 * Alihkan penanggung jawab tahap tim ke anggota lain unit itu (mis. yang memulai sedang cuti).
 * Pembagian tugas detail tetap urusan internal sub-tim; portal hanya mencatat siapa yang memegang.
 */
class ReassignStage
{
    public function __construct(private StageGuard $guard) {}

    public function handle(RequestStage $s, User $to): void
    {
        DB::transaction(function () use ($s, $to) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s);
            if (! $to->is_active || ! in_array($s->team_id, $to->workTeamIds(), true)) {
                $this->guard->fail('user_id', "{$to->name} bukan anggota aktif {$s->team->name}.");
            }
            if ($s->assignee_id === $to->id) {
                return;
            }
            $from = $s->assignee?->name;
            $s->update(['assignee_id' => $to->id]);
            Activity::log($r, 'stage_reassigned', "Langkah \"{$s->name}\" dialihkan ".($from ? "dari {$from} " : '')."ke {$to->name}.", true);
            if ($to->id !== auth()->id()) {
                $to->notify(new PortalNotification("Langkah dialihkan kepada Anda: {$s->name}", "{$r->ticket_no} — {$r->title}", "/permohonan/{$r->id}", 'info', 'Langkah dialihkan kepada Anda', "{$r->ticket_no} · {$r->service->name}", true));
            }
        });
    }
}
