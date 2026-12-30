<?php

namespace App\Support;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Workflow\Actions\Consolidate;
use App\Workflow\AnswerRepair;
use App\Workflow\Definition;
use App\Workflow\Handover;
use App\Workflow\OptionalSuggest;
use App\Workflow\StageOutputs;
use App\Workflow\WorkflowEngine;

/**
 * Menyusun daftar tombol tindakan untuk satu tahap, sesuai jenis dan status tahap.
 * Ini hanya untuk tampilan: setiap tindakan tetap diperiksa ulang di server (Access + StageGuard).
 */
class StageActionsPresenter
{
    /** Tujuan "Kembalikan" ke OPD pemohon, di samping kunci langkah. */
    public const OPD = '@opd';

    /** Tindakan yang tersedia untuk satu tahap (dipanggil hanya bila pengguna berhak bertindak). */
    public static function for(RequestStage $s, ServiceRequest $r, $stagesByKey): array
    {
        $a = [];
        $active = in_array($s->status, ['ready', 'in_progress', 'waiting_opd'], true);
        if ($s->type === 'verification' && in_array($s->status, ['ready', 'in_progress'], true)) {
            $optional = $r->stages->where('phase_key', $s->phase_key)->where('optional', true)->values();
            $a[] = ['type' => 'verify', 'optional' => $optional->map(fn ($o) => ['key' => $o->stage_key, 'name' => $o->name, 'hint' => self::hint($r, $o->stage_key),
                'suggested' => OptionalSuggest::forKey($r, $o->stage_key)])->all(),
                // UB-7: isian bertanda periksa beserta petunjuk dan nilainya, langsung di dialog verifikasi.
                'checks' => self::checks($r, $s, auth()->user())];
            $a[] = ['type' => 'return_to_opd', 'fields' => AnswerRepair::offer($r, $s)];
            $a[] = ['type' => 'reject', 'has_account' => $r->user_id !== null];
        }
        if ($s->type === 'consolidation' && $s->status === 'ready' && $s->notice !== 'menunggu_tinjauan') {
            $def = Definition::of($r->version);
            $a[] = ['type' => 'consolidate', 'result_label' => $def->phase($s->phase_key)['result_label'] ?? 'Hasil layanan',
                'is_last' => ! $def->nextPhase($s->phase_key), 'next' => $def->nextPhase($s->phase_key)['name'] ?? null,
                'attachments' => Consolidate::officialOutputs($r->id, $s->phase_key)->with('uploader')->orderBy('id')->get()->map(fn ($o) => OutputPresenter::row($o))->all()];
        }
        if (in_array($s->type, ['team', 'consolidation'], true) && $active && $s->notice !== 'menunggu_tinjauan' && ($targets = self::targets($s, $r, $stagesByKey))) {
            $a[] = ['type' => 'send_back', 'targets' => $targets, 'fields' => $s->type === 'team' ? AnswerRepair::offer($r, $s) : []];
        }
        if ($s->type === 'team' && $active && $s->notice === 'berkas_dikembalikan') {
            $a[] = ['type' => 'dismiss_notice'];
        }
        if ($s->type === 'team') {
            if (in_array($s->status, ['in_progress', 'waiting_opd'], true)) {
                $members = $s->team->workers()->orderBy('name')->get(['users.id', 'users.name']);
                if ($members->count() > 1 || ($s->assignee_id && ! $members->contains('id', $s->assignee_id))) {
                    $a[] = ['type' => 'reassign', 'current' => $s->assignee_id, 'members' => $members->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values()->all()];
                }
            }
            if ($s->status === 'ready') {
                $a[] = ['type' => 'accept'];
            }
            if (in_array($s->status, ['in_progress', 'waiting_opd'], true)) {
                $set = Definition::of($r->version)->packages();
                $cards = $s->package ? $set->cards($s->package->code, ['manual', 'stage_start']) : collect();
                // Tugas tanpa formulir tambahan: tim memakai pesan, yang bisa dibalas OPD dengan tulisan atau berkas (docs/28 B3).
                if ($cards->isNotEmpty()) {
                    $a[] = ['type' => 'show_card', 'cards' => $cards->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'kind' => $c->kind])->values()->all()];
                }
                $a[] = ['type' => 'message'];
                if ($r->items->where('stage_key', $s->stage_key)->isNotEmpty()) {
                    $a[] = ['type' => 'decide_items'];
                }
                $openCards = $r->cards->where('request_stage_id', $s->id)->where('kind', 'request')->where('status', 'open')->count();
                $hasCompleteCard = $s->package && $set->cards($s->package->code, 'complete')->isNotEmpty();
                // Tugas yang dibagi ke sub-tim selesai lewat bagian-bagiannya, bukan tombol ini.
                if (! $s->hasParts()) {
                    $a[] = ['type' => 'complete', 'blocked' => $openCards > 0, 'info_card' => $hasCompleteCard,
                        'outputs' => StageOutputs::defs($r, $s), 'next' => Handover::next($r, $s)];
                }
            }
            if ($s->status === 'review') {
                $a[] = ['type' => 'resolve_review', 'outputs' => array_map(fn ($o) => ['required' => false] + $o, StageOutputs::defs($r, $s))];
            }
        }
        if ($s->type !== 'team' && $s->status === 'review') {
            $a[] = ['type' => 'resolve_review'];
        }

        return $a;
    }

    /** Tujuan pengembalian: langkah sebelumnya di jalurnya, dan OPD pemohon untuk langkah tim. */
    private static function targets(RequestStage $s, ServiceRequest $r, $stagesByKey): array
    {
        $types = $s->type === 'consolidation' ? ['team'] : ['team', 'verification'];
        $out = collect(app(WorkflowEngine::class)->ancestors($r, $s))->map(fn ($k) => $stagesByKey[$k] ?? null)->filter()
            ->filter(fn ($t) => in_array($t->type, $types, true) && in_array($t->status, ['done', 'in_progress', 'waiting_opd'], true))
            ->map(fn ($t) => ['key' => $t->stage_key, 'name' => $t->name, 'team' => $t->team->name, 'asks_opd' => $t->type === 'verification'])->values()->all();

        return $s->type === 'team' ? [...$out, ['key' => self::OPD, 'name' => 'OPD pemohon', 'team' => $r->opd->name, 'asks_opd' => true]] : $out;
    }

    private static function hint(ServiceRequest $r, string $key): ?string
    {
        foreach (Definition::of($r->version)->allTeamStages() as $s) {
            if ($s['key'] === $key) {
                return $s['optional_hint'] ?? null;
            }
        }

        return null;
    }

    /** Isian kartu layanan fase ini yang bertanda "diperiksa Tim Verifikasi". */
    private static function checks(ServiceRequest $r, RequestStage $s, User $u): array
    {
        return $r->cards->where('purpose', 'service')->where('request_stage_id', $s->id)
            ->flatMap(fn ($ci) => collect($ci->components ?? [])->filter(fn ($c) => ! empty($c['verify']))
                ->map(fn ($c) => ['card' => $ci->title] + CardPresenter::component($c, $ci, $r, $u, [])))->values()->all();
    }
}
