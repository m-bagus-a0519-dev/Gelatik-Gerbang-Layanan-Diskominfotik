<?php

namespace App\Support;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use App\Workflow\Definition;
use App\Workflow\PhaseManager;
use Illuminate\Support\Collection;

/**
 * Keluaran tahap tim untuk halaman permohonan (Fitur baris 36): keluaran yang dilampirkan satu tahap, dan masukan
 * yang dibutuhkan paket tahap itu dari tim lain beserta keluaran yang sudah tersedia (atau belum).
 */
final class OutputPresenter
{
    public static function row(StageOutput $o): array
    {
        return ['id' => $o->id, 'key' => $o->output_key, 'label' => $o->label, 'official' => $o->official,
            'file' => $o->original_name, 'size' => $o->size, 'link' => $o->link, 'download' => $o->path ? "/keluaran/{$o->id}" : null,
            'text' => $o->text, 'replaced' => $o->replaced_at !== null, 'by' => $o->uploader?->name, 'created_at' => $o->created_at->toIso8601String()];
    }

    public static function ofStage(ServiceRequest $r, RequestStage $s): array
    {
        return $r->outputs->where('request_stage_id', $s->id)->map(fn ($o) => self::row($o))->values()->all();
    }

    /** Masukan paket tahap ini: [{ref, label, package, outputs: [...]}]; outputs kosong = belum dikirim tim penghasilnya. */
    public static function needs(ServiceRequest $r, RequestStage $s): array
    {
        if (! $s->package) {
            return [];
        }
        $set = Definition::of($r->version)->packages();
        $stagesByPkg = $r->stages->filter(fn ($x) => $x->package)->groupBy(fn ($x) => $x->package->code);
        $out = [];
        // Layanan dari penyusun alur: sumbernya mengikuti garis (dihitung saat diterjemahkan), bukan rujukan paket.
        $stage = collect(Definition::of($r->version)->allTeamStages())->firstWhere('key', $s->stage_key);
        foreach ($stage['reads'] ?? $set->inputs($s->package->code) as $ref) {
            [$code, $key] = array_pad(explode(':', $ref, 2), 2, '');
            $label = collect($set->outputs($code))->firstWhere('key', $key)['label'] ?? $key;
            $from = ($stagesByPkg[$code] ?? collect())->pluck('id')->all();
            $out[] = ['ref' => $ref, 'label' => $label, 'package' => $set->package($code)?->name ?? $code,
                'outputs' => $r->outputs->where('output_key', $key)->whereIn('request_stage_id', $from)->map(fn ($o) => self::row($o))->values()->all()];
        }

        return $out;
    }

    /**
     * Kiriman semua tim sebelum tahap ini di jalurnya, terdekat lebih dulu, lalu dari bagian yang sudah lewat (docs/28 R4):
     * [{key, from, team, outputs}]. Yang sudah diganti tetap disertakan di belakang penggantinya.
     */
    public static function received(ServiceRequest $r, RequestStage $s): array
    {
        return self::upstream($r, $s)->where('type', 'team')
            ->map(fn ($x) => ['key' => $x->stage_key, 'from' => $x->name, 'team' => $x->team->name,
                'outputs' => $r->outputs->where('request_stage_id', $x->id)->sortBy(fn ($o) => [$o->replaced_at !== null, $o->id])->map(fn ($o) => self::row($o))->values()->all()])
            ->filter(fn ($x) => $x['outputs'] !== [])->values()->all();
    }

    /** Semua langkah sebelum tahap ini: di jalurnya, terdekat lebih dulu, lalu semua langkah di bagian yang sudah lewat. */
    public static function upstream(ServiceRequest $r, RequestStage $s): Collection
    {
        $position = $r->phases->pluck('position', 'phase_key');
        $before = $r->stages->filter(fn ($x) => ($position[$x->phase_key] ?? 0) < ($position[$s->phase_key] ?? 0)
            || ($s->gap && ! $x->gap && $x->phase_key === $s->phase_key))->sortByDesc(fn ($x) => [$position[$x->phase_key] ?? 0, $x->id]);

        return collect(self::path($r, $s))->concat($before)->unique('id')->values();
    }

    /** Catatan Verifikasi dan tim dari semua langkah yang sudah selesai sebelum tahap ini, juga dari bagian sebelumnya (F7): [{key, from, team, note}]. */
    public static function notes(ServiceRequest $r, RequestStage $s): array
    {
        return self::upstream($r, $s)->whereIn('type', ['verification', 'team'])
            ->filter(fn ($x) => $x->status === 'done' && filled($x->handover_note) && $x->handover_note !== PhaseManager::NOTHING_TO_CHECK)
            ->map(fn ($x) => ['key' => $x->stage_key, 'from' => $x->name, 'team' => $x->team->name, 'note' => $x->handover_note])->values()->all();
    }

    /** @return array<string, RequestStage> semua langkah sebelum tahap ini di bagian yang sama menurut garisnya, terdekat lebih dulu */
    private static function path(ServiceRequest $r, RequestStage $s): array
    {
        $stages = $r->stages->where('phase_key', $s->phase_key)->keyBy('stage_key');
        $seen = [];
        $queue = $s->after ?? [];
        while ($queue) {
            $key = array_shift($queue);
            if (isset($seen[$key]) || ! isset($stages[$key])) {
                continue;
            }
            $seen[$key] = $stages[$key];
            array_push($queue, ...($stages[$key]->after ?? []));
        }

        return $seen;
    }
}
