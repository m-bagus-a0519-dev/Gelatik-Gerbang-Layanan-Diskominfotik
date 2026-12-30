<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\CardInstance;
use App\Models\CatalogApp;
use App\Models\DocumentTemplate;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Workflow\Definition;
use App\Workflow\Handover;
use App\Workflow\ItemOffer;
use Illuminate\Support\Arr;

/**
 * Menyusun data permohonan untuk halaman React (ringkasan untuk daftar, detail untuk halaman permohonan).
 * OPD tidak menerima catatan internal. Daftar tombol tindakan per tahap disusun StageActionsPresenter.
 */
class RequestPresenter
{
    /** @param  list<int>|null  $reach  Access::inquiryReach($u), dihitung sekali per halaman */
    public static function summary(ServiceRequest $r, ?User $u = null, ?array $reach = []): array
    {
        $isOpd = $u?->role === Role::Opd;
        $data = [
            'id' => $r->id,
            'ticket_no' => $r->ticket_no,
            'title' => $r->title,
            'status' => $r->status,
            'status_label' => $r->statusLabel(),
            'display_status' => $r->displayStatus(),
            'is_emergency' => ($r->version->definition['verification_mode'] ?? 'manual') === 'auto',
            'is_stalled' => StageStats::isStalled($r),
            'service' => ['id' => $r->service->id, 'name' => $r->service->name, 'icon' => $r->service->icon, 'code' => $r->service->code],
            'opd' => ['id' => $r->opd->id, 'name' => $r->opd->name, 'short' => $r->opd->short],
            'progress' => $r->progress(),
            'phase' => $r->phases->firstWhere('phase_key', $r->current_phase)?->name,
            'phase_count' => $r->phases->count(),
            'phase_position' => $r->phases->firstWhere('phase_key', $r->current_phase)?->position,
            'active_stages' => $r->stages->filter->isActive()->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'status' => $s->status,
                'team_id' => $s->team_id,
                'team' => $s->team->name,
                'color' => $s->team->color,
                'assignee' => $isOpd ? null : ($s->relationLoaded('assignee') ? $s->assignee?->name : null),
            ])->values(),
            // Admin OPD melihat permohonan rekan, jadi perlu tahu siapa pengajunya.
            'applicant' => $isOpd && $u->is_opd_admin ? ($r->user_id === $u->id ? 'Anda' : $r->applicantName()) : null,
            'channel' => $r->channel,
            'submitted_at' => $r->submitted_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];

        if ($u && ! $isOpd) {
            $data['inquiry_teams'] = $r->isClosed() ? [] : Access::teamsWithin($r, $reach);
            $data['can_inquire'] = $data['inquiry_teams'] !== [];
        }

        return $data;
    }

    /** Definisi alur tanpa petunjuk internal (cara memeriksa, tim penerima, catatan pilihan langkah) untuk OPD. */
    private static function definitionForOpd(array $node, bool $component = false): array
    {
        $hidden = ['verify_hint', 'recipients', 'optional_hint', ...($component ? ['verify'] : [])];
        $out = [];
        foreach ($node as $k => $v) {
            if (is_string($k) && in_array($k, $hidden, true)) {
                continue;
            }
            // Anak langsung dari "components" adalah isian formulir; "verify" di fase tetap dipakai diagram.
            $out[$k] = is_array($v) ? self::definitionForOpd($v, $k === 'components' || ($component && is_int($k))) : $v;
        }

        return $out;
    }

    public static function detail(ServiceRequest $r, User $u): array
    {
        $r->load(['service', 'opd', 'user', 'phases', 'stages.team.parent', 'stages.package', 'items.packageItem.package', 'cards.attachments', 'results.sender', 'outputs.uploader', 'activities.user', 'inquiries.sender', 'inquiries.answerer', 'inquiries.team', 'version']);
        $isOpd = $u->role === Role::Opd;
        $templates = DocumentTemplate::pluck('name', 'id');
        $catalog = CatalogApp::whereIn('id', $r->items->pluck('data.catalog_app_id')->filter())->get()->keyBy('id');
        $stagesByKey = $r->stages->keyBy('stage_key');

        $stages = $r->stages->map(function (RequestStage $s) use ($u, $r, $stagesByKey, $isOpd) {
            $can = ! $r->isClosed() && Access::canActOnStage($u, $s);
            $canCoord = ! $r->isClosed() && Access::canCoordinateStage($u, $s);
            $actions = [];
            if ($can) {
                $actions = StageActionsPresenter::for($s, $r, $stagesByKey);
            }
            if ($canCoord && $s->optional && in_array($s->status, ['waiting', 'ready', 'in_progress', 'waiting_opd'], true)) {
                $actions[] = ['type' => 'skip_stage'];
            }
            $reviewFrom = $s->review_by_stage_id ? $r->stages->firstWhere('id', $s->review_by_stage_id) : null;

            return [
                'id' => $s->id, 'key' => $s->stage_key, 'phase' => $s->phase_key, 'type' => $s->type, 'name' => $s->name,
                'status' => $s->status, 'optional' => $s->optional, 'selected' => $s->selected, 'gap' => $s->gap,
                'after' => $s->after ?? [],
                'team' => ['id' => $s->team->id, 'name' => $s->team->name, 'code' => $s->team->code, 'color' => $s->team->color],
                'package' => $s->package?->name,
                'notice' => $s->notice,
                'handover_note' => $u->role === Role::Opd ? null : $s->handover_note,
                'review' => $s->status === 'review' && ! ($u->role === Role::Opd) ? ['from' => $reviewFrom?->name, 'note' => $s->review_note] : null,
                'started_at' => $s->started_at?->toIso8601String(),
                'completed_at' => $s->completed_at?->toIso8601String(),
                // Penanggung jawab hanya untuk internal; OPD cukup melihat nama tim.
                'assignee' => $u->role === Role::Opd ? null : $s->assignee?->name,
                'can_act' => $can || $actions !== [],
                'actions' => $actions,
                'work' => StageWorkPresenter::for($s, $r, $u, $can),
                'inputs' => match (true) {
                    $isOpd => [],
                    $s->type === 'team' => CardPresenter::stageInputs($s, $r, $u),
                    $s->type === 'verification' => CardPresenter::verificationInputs($s, $r, $u),
                    default => [],
                },
                'texts' => $isOpd || $s->type !== 'team' ? null : Handover::texts($r, $s),
                'unchosen' => $isOpd || $s->type !== 'team' ? [] : ItemOffer::unchosen($r, $s),
                // Keluaran tahap ini dan keluaran tim lain yang dibutuhkan paketnya (serah terima antartim), hanya internal.
                'outputs' => $isOpd ? [] : OutputPresenter::ofStage($r, $s),
                'needs' => $isOpd || $s->type !== 'team' ? [] : OutputPresenter::needs($r, $s),
                'received' => $isOpd || ! in_array($s->type, ['team', 'consolidation'], true) ? [] : OutputPresenter::received($r, $s),
                'notes' => $isOpd || ! in_array($s->type, ['team', 'consolidation'], true) ? [] : OutputPresenter::notes($r, $s),
                'opd_wait_seconds' => $s->opd_wait_seconds + ($s->waiting_since ? WorkingDays::seconds($s->waiting_since, now()) : 0),
            ];
        })->values();

        $def = Definition::of($r->version);
        $hasActionableStage = $stages->contains(fn ($s) => $s['can_act'] && $s['actions'] !== []);

        return [
            'request' => self::summary($r) + [
                'user' => $r->applicantName(),
                'letter' => LetterPresenter::for($r, $u),
                // Tanda kepercayaan pemohon bagi tim (docs/18 §2); OPD tidak perlu melihatnya.
                'applicant_level' => $isOpd || ! $r->user ? null : OpdAccounts::level($r->user),
                'current_phase' => $r->current_phase,
                'completed_at' => $r->completed_at?->toIso8601String(),
                'can_cancel' => (Access::isOpdOf($u, $r) || ($r->user_id === null && $u->isVerifier())) && ! $r->isClosed(),
                'can_close_wait' => $r->status === 'jeda' && ($u->isSuperadmin() || $u->isVerifier()),
                'can_inquire' => Access::canInquire($u, $r) && ! $r->isClosed(),
                'viewing_as_supervisor' => ! $isOpd && $u->isSupervisor() && ! $hasActionableStage,
                'verification_mode' => $def->verificationMode(),
            ],
            'phases' => $r->phases->map(fn ($p) => [
                'key' => $p->phase_key, 'name' => $p->name, 'position' => $p->position, 'status' => $p->status, 'opened_by' => $p->opened_by,
                'result_label' => $def->phase($p->phase_key)['result_label'] ?? null,
            ])->values(),
            'stages' => $stages,
            'definition' => $isOpd ? self::definitionForOpd($r->version->definition) : $r->version->definition,
            // Nama tim untuk langkah yang belum dibuat (fase berikutnya), agar diagram tidak menampilkan kode tim.
            'teamNames' => \App\Models\Team::query()->pluck('name', 'code'),
            'layout' => $r->version->layout,
            'items' => $r->items->map(fn ($i) => [
                'id' => $i->id, 'stage_key' => $i->stage_key, 'name' => $i->packageItem->name, 'package' => $i->packageItem->package->name,
                'fields' => $i->packageItem->fields ?? [], 'data' => $i->data ?? [],
                'catalog' => isset($i->data['catalog_app_id']) && ($a = $catalog[$i->data['catalog_app_id']] ?? null) ? ['name' => $a->data_description ?: $a->name, 'app' => $a->name, 'opd' => $a->opd_name] : null,
                'decision' => $i->decision, 'decision_note' => $i->decision_note,
                'can_decide' => (bool) $stages->first(fn ($s) => $s['key'] === $i->stage_key && in_array('decide_items', array_column($s['actions'], 'type'), true)),
            ])->values(),
            'cards' => $r->cards->map(fn (CardInstance $c) => CardPresenter::card($c, $r, $u, $templates))->values(),
            'results' => $r->results->map(fn ($res) => [
                'id' => $res->id, 'title' => $res->title, 'phase' => $res->phase_key, 'file' => $res->original_name, 'link' => $res->link,
                'note' => $res->note, 'message' => $res->message, 'can_message' => OnBehalf::managesLink($u, $r), 'sender' => $isOpd ? OfficerNames::forOpd($res->sender) : $res->sender?->name, 'created_at' => $res->created_at->toIso8601String(),
                'download' => $res->path ? "/hasil/{$res->id}" : null,
                'replaced' => (bool) $res->replaced_by,
                // Lampiran teknis dari tim (keluaran bertanda lampiran resmi) yang ikut hasil ini.
                'attachments' => $r->outputs->where('result_id', $res->id)->map(fn ($o) => ($isOpd ? ['by' => OfficerNames::forOpd($o->uploader)] : []) + Arr::except(OutputPresenter::row($o), 'text'))->values(),
                'can_reissue' => ! $res->replaced_by && ($u->isSuperadmin() || $u->isVerifier()),
            ])->values(),
            'activities' => $r->activities->when($isOpd, fn ($c) => $c->where('internal', false))->map(fn ($a) => [
                'id' => $a->id, 'action' => $a->action, 'description' => $isOpd ? OfficerNames::description($a) : $a->description, 'internal' => $a->internal,
                // OPD melihat tim, bukan nama petugas; label peran tidak diulang.
                'user' => $isOpd ? OfficerNames::forOpd($a->user) : $a->user?->name,
                'role' => $isOpd && $a->user?->role !== Role::Opd ? null : $a->user?->unitLabel(), 'created_at' => $a->created_at->toIso8601String(),
            ])->values(),
            'inquiries' => $isOpd ? [] : $r->inquiries->map(fn ($q) => [
                'id' => $q->id, 'kind' => $q->kind, 'message' => $q->message, 'from' => $q->sender?->name, 'team' => $q->team?->name,
                'answer' => $q->answer, 'answered_by' => $q->answerer?->name, 'answered_at' => $q->answered_at?->toIso8601String(),
                'created_at' => $q->created_at->toIso8601String(),
                'can_answer' => ! $q->answer && ($u->isSuperadmin() || ($q->team_id && in_array($q->team_id, $u->teamScopeIds(), true)) || (! $q->team_id && $u->isVerifier())),
            ])->values(),
            'inquiry_teams' => Access::inquirableTeamsFor($u, $r),
        ];
    }
}
