<?php

namespace App\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageDesignation;
use App\Models\StagePart;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Bagian sub-tim dan penunjukan pada satu tahap tim: menyalin bagian dari paket (salinan versi layanan), siapa yang ditunjuk,
 * siapa yang layak ditunjuk, dan keterangan "diselesaikan oleh X (ditunjuk: Y)" untuk riwayat. Penunjukan hanya penanda.
 */
final class StageParts
{
    /** Salin bagian paket ke tahap ini bila belum ada. Aman dipanggil berulang. */
    public static function ensure(RequestStage $s, ServiceRequest $r): void
    {
        if ($s->type !== 'team' || ! $s->package || $s->parts()->exists()) {
            return;
        }
        foreach (Definition::of($r->version)->packages()->parts($s->package->code) as $p) {
            if (Team::whereKey($p['team_id'])->exists()) {
                StagePart::create(['request_stage_id' => $s->id, 'part_key' => $p['key'], 'name' => $p['name'], 'team_id' => $p['team_id'], 'output_keys' => $p['outputs'] ?? []]);
            }
        }
    }

    /** Nama orang yang ditunjuk untuk bagian itu, atau untuk seluruh tahap bila $part kosong. */
    public static function designated(RequestStage $s, ?StagePart $part): Collection
    {
        $ids = StageDesignation::where('request_stage_id', $s->id)->where('stage_part_id', $part?->id)->pluck('user_id');

        return User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }

    /** ", diselesaikan oleh X (ditunjuk: Y, Z)" bila ada yang ditunjuk; kosong bila tidak ada penunjukan. */
    public static function byNote(RequestStage $s, ?StagePart $part): string
    {
        $names = self::designated($s, $part)->pluck('name');
        $by = auth()->user();

        return $names->isEmpty() || ! $by ? '' : ", diselesaikan oleh {$by->name} (ditunjuk: {$names->implode(', ')})";
    }

    /** Anggota aktif yang layak ditunjuk: unit bagian itu, atau tim tahap beserta sub-timnya bila untuk seluruh tahap. */
    public static function eligible(RequestStage $s, ?StagePart $part): Collection
    {
        $teams = $part ? [$part->team_id] : Team::whereIn('id', [$s->team_id])->orWhere('parent_id', $s->team_id)->pluck('id')->all();

        return User::where('is_active', true)->whereHas('memberships', fn ($m) => $m->where('role', 'anggota')->whereIn('team_id', $teams))->orderBy('name')->get();
    }

    /** Koordinator tim tahap (atau tim induknya) yang diberi tahu saat bagian selesai atau dilewati. */
    public static function coordinators(RequestStage $s): Collection
    {
        $ids = array_filter([$s->team_id, $s->team->parent_id]);

        return User::where('is_active', true)->whereHas('memberships', fn ($m) => $m->where('role', 'koordinator')->whereIn('team_id', $ids))->get();
    }

    public static function allResolved(RequestStage $s): bool
    {
        return $s->parts()->exists() && ! $s->parts()->where('status', 'pending')->exists();
    }
}
