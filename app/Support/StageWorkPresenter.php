<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StagePart;
use App\Models\User;
use App\Workflow\Definition;
use App\Workflow\Handover;
use App\Workflow\StageParts;

/**
 * Isi "bagian sub-tim, penunjukan, dan draf" satu tahap tim untuk halaman permohonan (kunci `work` di data tahap).
 * Hanya untuk pegawai dan pimpinan; OPD tidak melihatnya. Tombol hanya tampilan: server memeriksa ulang hak dan status.
 */
final class StageWorkPresenter
{
    public static function for(RequestStage $s, ServiceRequest $r, User $u, bool $canAct): ?array
    {
        if ($s->type !== 'team' || $u->role === Role::Opd) {
            return null;
        }
        $started = in_array($s->status, ['in_progress', 'waiting_opd'], true);
        $manage = Access::canCoordinateStage($u, $s) && in_array($s->status, ['ready', 'in_progress', 'waiting_opd'], true);
        $defs = collect($s->package ? Definition::of($r->version)->packages()->outputs($s->package->code) : [])->keyBy('key');
        $designated = StageParts::designated($s, null);

        return [
            'designated' => $designated->map->only(['id', 'name'])->values(),
            'i_am_designated' => $designated->contains('id', $u->id),
            'draft' => $canAct ? $s->draft : null,
            'next' => $canAct && $started && $s->hasParts() ? Handover::next($r, $s) : [],
            'can_designate' => $manage,
            'candidates' => $manage ? self::people(StageParts::eligible($s, null)) : [],
            'parts' => $s->parts()->with(['team', 'completer'])->get()->map(fn (StagePart $p) => self::part($p, $s, $u, $canAct, $started, $manage, $defs))->values(),
        ];
    }

    private static function part(StagePart $p, RequestStage $s, User $u, bool $canAct, bool $started, bool $manage, $defs): array
    {
        $designated = StageParts::designated($s, $p);
        $pending = $p->isPending();

        return [
            'key' => $p->part_key, 'name' => $p->name, 'team' => $p->team->name, 'team_id' => $p->team_id, 'status' => $p->status,
            'outputs' => collect($p->output_keys ?? [])->map(fn ($k) => $defs[$k] ?? null)->filter()->values(),
            'designated' => $designated->map->only(['id', 'name'])->values(), 'i_am_designated' => $designated->contains('id', $u->id),
            'by' => $p->completer?->name, 'at' => $p->completed_at?->toIso8601String(), 'note' => $p->note, 'skip_reason' => $p->skip_reason,
            'draft' => $canAct && $pending ? $p->draft : null,
            'can_complete' => $canAct && $started && $pending, 'can_skip' => $manage && $started && $pending, 'can_designate' => $manage && $pending,
            'candidates' => $manage && $pending ? self::people(StageParts::eligible($s, $p)) : [],
        ];
    }

    private static function people($users): array
    {
        return $users->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values()->all();
    }
}
