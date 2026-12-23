<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\RequestStage;
use App\Models\StageDesignation;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Workflow\StageGuard;
use App\Workflow\StageParts;
use Illuminate\Support\Facades\DB;

/**
 * Koordinator menunjuk satu orang atau lebih untuk seluruh tugas atau satu bagian (boleh kosong = hapus penunjukan).
 * Penunjukan penanda saja: tidak mengunci siapa pun. Yang ditunjuk diberi tahu. Hak koordinator diperiksa di controller.
 */
class DesignateStage
{
    public function __construct(private StageGuard $guard) {}

    /** @param  int[]  $userIds */
    public function handle(RequestStage $s, ?string $partKey, array $userIds): void
    {
        DB::transaction(function () use ($s, $partKey, $userIds) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->active($s);
            StageParts::ensure($s, $r);
            $part = $partKey ? ($s->parts()->where('part_key', $partKey)->first() ?? $this->guard->fail('part', 'Bagian tidak dikenal.')) : null;
            if ($part && ! $part->isPending()) {
                $this->guard->fail('part', 'Bagian ini sudah diselesaikan atau dilewati.');
            }
            $eligible = StageParts::eligible($s, $part)->keyBy('id');
            $users = collect($userIds)->unique()->map(fn ($id) => $eligible[$id] ?? $this->guard->fail('user_ids', 'Hanya anggota aktif unit ini yang bisa ditunjuk.'));
            $before = StageDesignation::where('request_stage_id', $s->id)->where('stage_part_id', $part?->id)->pluck('user_id');
            StageDesignation::where('request_stage_id', $s->id)->where('stage_part_id', $part?->id)->delete();
            foreach ($users as $u) {
                StageDesignation::create(['request_stage_id' => $s->id, 'stage_part_id' => $part?->id, 'user_id' => $u->id, 'designated_by' => auth()->id()]);
            }
            $what = $part ? "bagian \"{$part->name}\" pada \"{$s->name}\"" : "\"{$s->name}\"";
            Activity::log($r, 'stage_designated', $users->isEmpty() ? "Penunjukan untuk {$what} dihapus." : 'Ditunjuk untuk '.$what.': '.$users->pluck('name')->implode(', ').'.', true);
            $this->notify($users->reject(fn (User $u) => $before->contains($u->id) || $u->id === auth()->id()), $r, $what);
        });
    }

    private function notify($users, $r, string $what): void
    {
        foreach ($users as $u) {
            $u->notify(new PortalNotification("Anda ditunjuk: {$what}", "{$r->ticket_no} — {$r->title}", "/permohonan/{$r->id}", 'info', 'Anda ditunjuk', "{$r->ticket_no} · {$r->service->name}", true));
        }
    }
}
