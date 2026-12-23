<?php

namespace App\Support;

use App\Models\Inquiry;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageDesignation;
use App\Models\Team;
use App\Models\User;

/**
 * Presenter beranda koordinator "Papan Tim {nama}" (docs/16 §7):
 * papan 4 kolom (Siap dikerjakan, Sedang dikerjakan, Menunggu OPD, Perlu keputusan Anda),
 * beban per anggota (oranye bila ≥4 langkah), dan rata-rata waktu penyelesaian 30 hari tanpa waktu OPD.
 */
final class CoordinatorDashboard
{
    public static function for(User $u): ?array
    {
        if (! $u->isCoordinator()) {
            return null;
        }

        $rootIds = $u->memberships()->where('role', 'koordinator')->pluck('team_id')->all();
        $roots = Team::whereIn('id', $rootIds)->with(['children', 'workers', 'children.workers'])->get();

        $boards = $roots->map(function (Team $root) {
            $family = collect([$root])->concat($root->children);
            $teamIds = $family->pluck('id')->all();

            $stages = RequestStage::with(['request.opd', 'request.service', 'request.version', 'team', 'assignee'])
                ->whereIn('team_id', $teamIds)
                ->where('type', 'team')
                ->whereHas('request', fn ($q) => $q->whereNotIn('status', array_merge(ServiceRequest::CLOSED, ['draft'])))
                ->get();

            $stageIds = $stages->pluck('id')->all();
            $designations = $stageIds
                ? StageDesignation::with('user:id,name')->whereIn('request_stage_id', $stageIds)->get()->groupBy('request_stage_id')
                : collect();

            $card = fn (RequestStage $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'team' => $s->team->name,
                'status' => $s->status,
                'assignee' => $s->assignee?->name,
                'designated' => ($designations[$s->id] ?? collect())->pluck('user.name')->filter()->unique()->values()->all(),
                'request' => [
                    'id' => $s->request->id, 'ticket_no' => $s->request->ticket_no, 'title' => $s->request->title,
                    'opd' => $s->request->opd->short ?: $s->request->opd->name, 'service' => $s->request->service->name,
                ],
                'since' => ($s->started_at ?? $s->updated_at)->toIso8601String(),
                'stalled' => StageStats::stageStalled($s, $s->request),
            ];

            $ready = $stages->where('status', 'ready')->map($card)->values()->all();
            $inProgress = $stages->where('status', 'in_progress')->map($card)->values()->all();
            $waitingOpd = $stages->where('status', 'waiting_opd')->map($card)->values()->all();

            // Perlu keputusan Anda: teguran ke tim + langkah review + langkah tertahan.
            $decisions = [];
            $openInquiries = Inquiry::with(['request', 'sender', 'team'])
                ->whereNull('answer')
                ->whereIn('team_id', $teamIds)
                ->latest()->limit(6)->get();
            foreach ($openInquiries as $q) {
                $decisions[] = [
                    'id' => 'inq-'.$q->id,
                    'kind' => $q->kind === 'teguran' ? 'Teguran pimpinan' : 'Pertanyaan pimpinan',
                    'tone' => 'danger',
                    'title' => "{$q->request->ticket_no} · {$q->request->title}",
                    'sub' => "{$q->sender->name}: \"{$q->message}\"",
                    'href' => "/permohonan/{$q->request->id}",
                ];
            }
            foreach ($stages->filter(fn ($s) => $s->status === 'review' || StageStats::stageStalled($s, $s->request))->take(8) as $s) {
                $decisions[] = [
                    'id' => 'stg-'.$s->id,
                    'kind' => $s->status === 'review' ? 'Tinjauan ulang' : 'Langkah tertahan',
                    'tone' => 'warning',
                    'title' => "{$s->name} — {$s->request->title}",
                    'sub' => "{$s->request->ticket_no} · {$s->team->name}".($s->assignee ? " · {$s->assignee->name}" : ''),
                    'href' => "/permohonan/{$s->request->id}",
                ];
            }

            // Beban anggota: jumlah langkah aktif per anggota di tim & sub-timnya.
            $workers = $family->flatMap->workers->unique('id')->sortBy('name')->values();
            $activeByUser = $stages->whereIn('status', ['in_progress', 'review'])->groupBy('assignee_id')->map->count();
            $memberLoad = $workers->map(function (User $w) use ($activeByUser) {
                $n = (int) ($activeByUser[$w->id] ?? 0);

                return ['id' => $w->id, 'name' => $w->name, 'active' => $n, 'overloaded' => $n >= 4];
            })->sortByDesc('active')->values()->all();

            // Rata-rata waktu penyelesaian 30 hari terakhir (tanpa waktu menunggu OPD).
            $done30 = RequestStage::whereIn('team_id', $teamIds)
                ->where('type', 'team')
                ->where('status', 'done')
                ->where('completed_at', '>=', now()->subDays(30))
                ->get(['started_at', 'completed_at', 'opd_wait_seconds']);
            $avgDays = null;
            if ($done30->isNotEmpty()) {
                $sum = $done30->sum(fn ($s) => WorkingDays::stage($s));
                $avgDays = round($sum / $done30->count(), 1);
            }

            return [
                'id' => $root->id,
                'name' => $root->name,
                'code' => $root->code,
                'color' => $root->color,
                'subteam_count' => $root->children->count(),
                'active_count' => count($ready) + count($inProgress) + count($waitingOpd),
                'columns' => [
                    'ready' => $ready,
                    'in_progress' => $inProgress,
                    'waiting_opd' => $waitingOpd,
                    'decisions' => $decisions,
                ],
                'member_load' => $memberLoad,
                'avg_completion_days' => $avgDays,
                'done_30d' => $done30->count(),
            ];
        })->values()->all();

        return $boards;
    }
}
