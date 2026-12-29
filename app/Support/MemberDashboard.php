<?php

namespace App\Support;

use App\Http\Controllers\DashboardController;
use App\Models\CardInstance;
use App\Models\Inquiry;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Models\User;
use App\Workflow\Actions\CloseByTeam;

/**
 * Presenter beranda anggota tim (docs/16 §6):
 * tugas berikutnya, antrean berlabel, menunggu OPD, akan datang, ringkasan minggu ini, dan kontribusi bulan ini.
 */
final class MemberDashboard
{
    public static function for(User $u): ?array
    {
        if (! $u->isWorker()) {
            return null;
        }

        $myStages = RequestStage::with(['request.service', 'request.opd', 'request.version', 'team', 'assignee'])
            ->whereHas('request', fn ($q) => $q->whereNotIn('status', ServiceRequest::CLOSED))
            ->where(fn ($w) => DashboardController::myWork($w, $u));

        $row = fn (RequestStage $s) => [
            'id' => $s->id, 'name' => $s->name, 'status' => $s->status, 'notice' => $s->notice, 'type' => $s->type,
            'team' => $s->team->name, 'color' => $s->team->color,
            'assignee' => $s->assignee?->name, 'mine' => $s->assignee_id === $u->id,
            'request' => [
                'id' => $s->request->id, 'ticket_no' => $s->request->ticket_no, 'title' => $s->request->title,
                'opd' => $s->request->opd->short ?: $s->request->opd->name, 'service' => $s->request->service->name,
            ],
            'emergency' => self::emergency($s->request),
            'since' => ($s->started_at ?? $s->updated_at)->toIso8601String(),
        ];

        // Pemohon tanpa akun (surat, bot): formulir yang terbuka diisi Tim Verifikasi, jadi itu pekerjaannya, bukan menunggu pihak lain.
        $fill = $u->isVerifier()
            ? RequestStage::with(['request.service', 'request.opd', 'request.version', 'team', 'assignee'])
                ->whereHas('request', fn ($q) => $q->whereNull('user_id')->whereNotIn('status', ServiceRequest::CLOSED))
                ->whereIn('id', CardInstance::where('kind', 'request')->where('status', 'open')->select('request_stage_id'))
                ->orderBy('id')->limit(25)->get()->unique('service_request_id')
            : collect();
        $urgent = ServiceVersion::where('definition->verification_mode', 'auto')->select('id');
        $queue = $fill->map(fn (RequestStage $s) => ['fill' => true] + $row($s))->concat((clone $myStages)
            ->whereIn('status', ['ready', 'in_progress', 'review'])->whereNotIn('id', $fill->pluck('id'))
            ->orderByDesc(ServiceRequest::selectRaw('count(*)')->whereColumn('service_requests.id', 'request_stages.service_request_id')->whereIn('service_version_id', $urgent))
            ->orderByRaw("case status when 'review' then 0 when 'ready' then 1 else 2 end")
            ->limit(25)->get()->map($row))->sortByDesc('emergency')->values();

        $waitingOpd = (clone $myStages)->where('status', 'waiting_opd')->whereNotIn('id', $fill->pluck('id'))->limit(10)->get()->map($row)->values();
        // Hasil akhir bagian yang ditutup tim bukan giliran Tim Verifikasi (docs/28 B7).
        $upcoming = (clone $myStages)->with(['request.stages', 'request.version'])->where('status', 'waiting')->limit(40)->get()
            ->reject(fn (RequestStage $s) => CloseByTeam::applies($s))->take(8)
            ->map(fn (RequestStage $s) => $row($s) + ['estimate' => StageStats::estimateForWaiting($s)])->values();

        $inquiries = Inquiry::with(['request', 'sender', 'team'])
            ->whereNull('answer')
            ->where(fn ($w) => $w->whereIn('team_id', $u->workTeamIds() ?: [0])
                ->when($u->isVerifier(), fn ($v) => $v->orWhereNull('team_id')))
            ->latest()->limit(6)->get()
            ->map(fn ($q) => [
                'id' => $q->id, 'kind' => $q->kind, 'message' => $q->message, 'from' => $q->sender->name,
                'team' => $q->team?->name ?? 'Tim Verifikasi',
                'request' => ['id' => $q->request->id, 'ticket_no' => $q->request->ticket_no, 'title' => $q->request->title],
                'created_at' => $q->created_at->toIso8601String(),
            ])->values();

        // Kartu sorotan "Tugas berikutnya": teguran pimpinan paling dulu, lalu langkah teratas di antrean.
        $nextTask = null;
        $nextTaskKey = null;
        if ($inquiries->isNotEmpty()) {
            $q = $inquiries->first();
            $nextTaskKey = 'inq-'.$q['id'];
            $nextTask = [
                'kind' => 'inquiry',
                'tag' => $q['kind'] === 'teguran' ? 'Teguran pimpinan' : 'Pertanyaan pimpinan',
                'title' => "{$q['request']['ticket_no']} — {$q['request']['title']}",
                'sub' => "{$q['from']}: \"{$q['message']}\"",
                'href' => "/permohonan/{$q['request']['id']}",
                'cta' => 'Jawab sekarang',
            ];
        } elseif ($queue->isNotEmpty()) {
            $s = $queue->first();
            $fills = ! empty($s['fill']);
            $nextTaskKey = 'stage-'.$s['id'];
            $nextTask = [
                'kind' => 'stage',
                'tag' => ($s['emergency'] ? 'Darurat · ' : '').($fills ? 'Isi data pemohon' : self::tag($s)),
                'title' => "{$s['name']} — {$s['request']['title']}",
                'sub' => "{$s['request']['ticket_no']} · {$s['request']['opd']} · {$s['team']}",
                'href' => "/permohonan/{$s['request']['id']}",
                'cta' => $fills ? 'Isi data' : ($s['status'] === 'review' ? 'Jawab tinjauan' : ($s['status'] === 'ready' ? 'Mulai kerjakan' : 'Lanjutkan')),
            ];
        }

        // Minggu ini: teguran belum dijawab + langkah aktif yang sudah berjalan paling lama.
        $thisWeek = [];
        foreach ($inquiries->take(3) as $q) {
            $thisWeek[] = [
                'label' => $q['kind'] === 'teguran' ? 'Teguran menunggu jawaban' : 'Pertanyaan menunggu jawaban',
                'title' => "{$q['request']['ticket_no']} · {$q['request']['title']}",
                'href' => "/permohonan/{$q['request']['id']}",
                'urgent' => true,
            ];
        }
        foreach ($queue->where('mine', true)->take(3) as $s) {
            $thisWeek[] = [
                'label' => $s['name'],
                'title' => "{$s['request']['ticket_no']} · {$s['request']['opd']}",
                'href' => "/permohonan/{$s['request']['id']}",
                'urgent' => $s['status'] === 'review',
            ];
        }

        // Kontribusi bulan ini: jumlah langkah selesai + rata-rata hari penyelesaian.
        $doneMonth = RequestStage::where('assignee_id', $u->id)
            ->where('status', 'done')
            ->where('completed_at', '>=', now()->startOfMonth())
            ->get(['started_at', 'completed_at', 'opd_wait_seconds']);
        $avgDays = null;
        if ($doneMonth->isNotEmpty()) {
            $totalDays = $doneMonth->sum(fn ($s) => WorkingDays::stage($s));
            $avgDays = round($totalDays / $doneMonth->count(), 1);
        }

        return [
            'teams' => $u->memberships()->with('team')->where('role', 'anggota')->get()->pluck('team.name')->filter()->values()->all(),
            'totalTodo' => $inquiries->count() + $queue->count(),
            'nextTask' => $nextTask,
            'nextTaskKey' => $nextTaskKey,
            'inquiries' => $inquiries->all(),
            'queue' => $queue->all(),
            'waitingOpd' => $waitingOpd->all(),
            'upcoming' => $upcoming->all(),
            'thisWeek' => array_slice($thisWeek, 0, 5),
            'contribution' => [
                'done_month' => $doneMonth->count(),
                'avg_days' => $avgDays,
            ],
        ];
    }

    private static function emergency(ServiceRequest $r): bool
    {
        return ($r->version->definition['verification_mode'] ?? 'manual') === 'auto';
    }

    private static function tag(array $s): string
    {
        return match (true) {
            $s['status'] === 'review' => 'Tinjauan ulang',
            $s['status'] === 'ready' => 'Siap dikerjakan',
            default => $s['mine'] ? 'Sedang Anda kerjakan' : 'Sedang dikerjakan tim',
        };
    }
}
