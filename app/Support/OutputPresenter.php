<?php

namespace App\Support;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use App\Workflow\Definition;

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
            'by' => $o->uploader?->name, 'created_at' => $o->created_at->toIso8601String()];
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

    /** Catatan dari semua langkah yang sudah selesai sebelum tahap ini di jalurnya (Verifikasi dan tim): [{from, team, note}]. */
    public static function notes(ServiceRequest $r, RequestStage $s): array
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

        return collect($seen)->filter(fn ($x) => $x->status === 'done' && filled($x->handover_note))
            ->map(fn ($x) => ['from' => $x->name, 'team' => $x->team->name, 'note' => $x->handover_note])->values()->all();
    }
}
