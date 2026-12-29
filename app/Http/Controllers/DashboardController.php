<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Integration\Intakes;
use App\Models\Announcement;
use App\Models\Inquiry;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\CoordinatorDashboard;
use App\Support\FeaturedServices;
use App\Support\MemberDashboard;
use App\Support\RequestPresenter;
use App\Support\StageStats;
use App\Support\SupervisorDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Beranda per peran: portal OPD, atau antrean kerja/pemantauan untuk peran internal. */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = $request->user();
        $with = ['service', 'opd', 'phases', 'stages.team', 'version'];

        if ($u->role === Role::Opd) {
            // Admin OPD bisa punya ratusan permohonan: angkanya dihitung basis data, yang dimuat hanya yang tampil.
            $mine = ServiceRequest::visibleTo($u);
            $openCards = fn ($q) => $q->where('kind', 'request')->where('status', 'open');
            $waiting = (clone $mine)->whereHas('cards', $openCards);
            $counts = (clone $mine)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

            return Inertia::render('Dashboard/Opd', [
                'stats' => [
                    'active' => (int) $counts->except([...ServiceRequest::CLOSED, 'draft'])->sum(),
                    'action' => (clone $waiting)->count(),
                    'done' => (int) ($counts['selesai'] ?? 0),
                ],
                // Keputusan UI/UX 16 Des: kartu "Menunggu Anda" menyebut siapa meminta apa, sejak kapan.
                'needAction' => (clone $waiting)->with([...$with, 'cards' => fn ($q) => $openCards($q)->with('stage.team')])->latest('updated_at')->limit(5)->get()->map(fn ($r) => RequestPresenter::summary($r) + [
                    'asks' => $r->cards
                        ->map(fn ($c) => ['title' => $c->title, 'team' => $c->stage?->team?->name, 'since' => $c->created_at->toIso8601String()])->values(),
                ])->values(),
                'recent' => (clone $mine)->with($with)->latest('updated_at')->limit(6)->get()->map(fn ($r) => RequestPresenter::summary($r) + ['estimate' => StageStats::remainingLabel($r)])->values(),
                // Hasil yang baru terbit tetap terlihat di Beranda selama dua minggu (docs/28 B7).
                'finished' => (clone $mine)->with($with)->where('status', 'selesai')->where('completed_at', '>=', now()->subDays(14))->latest('completed_at')->limit(3)->get()
                    ->map(fn ($r) => RequestPresenter::summary($r) + ['completed_at' => $r->completed_at?->toIso8601String()])->values(),
                'intakes' => Intakes::waitingFor($u),
                'announcements' => $this->opdAnnouncements($u),
                'services' => Service::where('is_active', true)->whereNotNull('active_version_id')->orderByDesc('featured')->orderBy('featured_order')->orderBy('name')->get(['id', 'code', 'name', 'icon', 'category', 'description', 'estimate_label', 'is_fast']),
                'featured' => FeaturedServices::list(6),
                'featuredSettings' => FeaturedServices::settings(),
                'lastRequested' => FeaturedServices::lastRequestedBy($u),
            ]);
        }

        $visible = ServiceRequest::visibleTo($u);
        $myStages = RequestStage::with(['request.service', 'request.opd', 'team', 'assignee'])
            ->whereHas('request', fn ($q) => $q->whereNotIn('status', ServiceRequest::CLOSED))
            ->where(fn ($w) => self::myWork($w, $u));
        $stageRow = fn (RequestStage $s) => [
            'id' => $s->id, 'name' => $s->name, 'status' => $s->status, 'notice' => $s->notice, 'type' => $s->type,
            'team' => $s->team->name, 'color' => $s->team->color,
            'assignee' => $s->assignee?->name, 'mine' => $s->assignee_id === $u->id,
            'request' => ['id' => $s->request->id, 'ticket_no' => $s->request->ticket_no, 'title' => $s->request->title, 'opd' => $s->request->opd->short ?: $s->request->opd->name, 'service' => $s->request->service->name],
            'since' => ($s->started_at ?? $s->updated_at)->toIso8601String(),
        ];

        // Hitung beban seluruh tim dalam 1 kueri agregasi (menghindari 3 kueri N+1 per tim induk).
        $loadByTeam = [];
        RequestStage::query()
            ->selectRaw('team_id, status, count(*) as n')
            ->whereIn('status', ['ready', 'in_progress', 'review', 'waiting'])
            ->whereHas('request', fn ($r) => $r->whereNotIn('status', ServiceRequest::CLOSED))
            ->groupBy('team_id', 'status')
            ->get()
            ->each(function ($row) use (&$loadByTeam) {
                $bucket = $row->status === 'waiting' ? 'waiting' : 'active';
                $loadByTeam[$row->team_id][$bucket] = ($loadByTeam[$row->team_id][$bucket] ?? 0) + (int) $row->n;
            });

        $teamLoad = Team::with('children:id,parent_id')->whereNull('parent_id')->where('kind', 'layanan')->get()->map(function ($t) use ($loadByTeam) {
            $ids = array_merge([$t->id], $t->children->pluck('id')->all());
            $active = $waiting = 0;
            foreach ($ids as $id) {
                $active += $loadByTeam[$id]['active'] ?? 0;
                $waiting += $loadByTeam[$id]['waiting'] ?? 0;
            }

            return ['name' => $t->name, 'code' => $t->code, 'color' => $t->color,
                // Tahap menunggu OPD bukan beban tim (Fitur baris 51).
                'active' => $active,
                'waiting' => $waiting];
        });

        $stalled = StageStats::stalled((clone $visible)->with($with)->oldest('updated_at')->orderBy('id'))->take(5)->collect();

        $inquiries = Inquiry::with(['request', 'sender', 'team'])->whereNull('answer')
            ->when($u->role === Role::Pegawai, fn ($q) => $q->where(fn ($w) => $w->whereIn('team_id', $u->teamScopeIds() ?: [0])
                ->when($u->isVerifier(), fn ($v) => $v->orWhereNull('team_id'))))
            ->when(in_array($u->role, [Role::Pimpinan], true), fn ($q) => $q->where('from_user_id', $u->id))
            ->latest()->limit(5)->get()->map(fn ($q) => [
                'id' => $q->id, 'kind' => $q->kind, 'message' => $q->message, 'from' => $q->sender->name, 'team' => $q->team?->name,
                'request' => ['id' => $q->request->id, 'ticket_no' => $q->request->ticket_no, 'title' => $q->request->title], 'created_at' => $q->created_at->toIso8601String(),
            ]);

        $counts = (clone $visible)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $scopeFilter = $request->input('lingkup');
        $member = MemberDashboard::for($u);
        $coordinatorBoards = CoordinatorDashboard::for($u);
        $supervisor = SupervisorDashboard::for($u, is_string($scopeFilter) ? $scopeFilter : null);

        return Inertia::render('Dashboard/Internal', [
            'stats' => [
                // B-1: perbaikan berkas menunggu OPD, bukan antrean Tim Verifikasi.
                'verifikasi' => (int) ($counts['verifikasi'] ?? 0),
                'diproses' => (int) ($counts['diproses'] ?? 0),
                'jeda' => ServiceRequest::scopeWaitingOpd(clone $visible)->count(),
                'selesai' => (int) ($counts['selesai'] ?? 0),
            ],
            'queue' => $member['queue'] ?? [],
            'waitingOpd' => $member['waitingOpd'] ?? [],
            'upcoming' => $member['upcoming'] ?? [],
            'coordination' => $this->coordination($u),
            'teamLoad' => $teamLoad,
            'stalled' => $stalled->map(fn ($r) => RequestPresenter::summary($r))->values(),
            'recent' => (clone $visible)->with($with)->latest('updated_at')->limit(6)->get()->map(fn ($r) => RequestPresenter::summary($r))->values(),
            'inquiries' => $inquiries,
            'member' => $member,
            'coordinatorBoards' => $coordinatorBoards ?? [],
            'supervision' => $supervisor,
            'stalledDays' => StageStats::defaultStallDays(),
        ]);
    }

    /** Tahap yang menjadi pekerjaan pengguna: verifikasi/konsolidasi bila anggota Tim Verifikasi, tahap tim di unit tempat ia anggota. */
    public static function myWork($q, User $u)
    {
        $work = $u->workTeamIds();
        if (! $work) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(fn ($w) => $w->where('type', 'team')->where(fn ($t) => $t->whereIn('team_id', $work)
            ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $work))))
            ->when($u->isVerifier(), fn ($w) => $w->orWhereIn('type', ['verification', 'consolidation']));
    }

    /**
     * Pemantauan koordinator: per tim yang ia koordinasikan, permohonan berjalan yang menyentuh tim atau sub-timnya,
     * dengan kemajuan tim dihitung otomatis dari tahap sub-tim (selesai/dilewati dibanding seluruh tahap tim itu).
     */
    private function coordination(User $u): array
    {
        if (! $u->isCoordinator()) {
            return [];
        }
        $roots = Team::whereIn('id', $u->memberships()->where('role', 'koordinator')->pluck('team_id'))->with('children')->get();

        return $roots->map(function (Team $t) {
            $ids = array_merge([$t->id], $t->children->pluck('id')->all());
            $stages = RequestStage::with(['request', 'team', 'assignee'])->whereIn('team_id', $ids)->where('type', 'team')
                ->whereHas('request', fn ($r) => $r->whereNotIn('status', array_merge(ServiceRequest::CLOSED, ['draft'])))->get();
            $requests = $stages->groupBy('service_request_id')->map(function ($ss) {
                $relevant = $ss->reject(fn ($s) => $s->optional && $s->selected === false);
                $done = $relevant->whereIn('status', ['done', 'skipped'])->count();
                $r = $ss->first()->request;

                return [
                    'id' => $r->id, 'ticket_no' => $r->ticket_no, 'title' => $r->title,
                    'done' => $done, 'total' => $relevant->count(),
                    'stages' => $relevant->sortBy('id')->map(fn ($s) => [
                        'name' => $s->name, 'team' => $s->team->name, 'status' => $s->status, 'assignee' => $s->assignee?->name,
                    ])->values(),
                ];
            })->sortBy(fn ($x) => $x['total'] ? $x['done'] / $x['total'] : 1)->values();

            return [
                'id' => $t->id, 'name' => $t->name, 'color' => $t->color,
                'subteams' => collect([$t])->concat($t->children)->map(fn ($x) => [
                    'name' => $x->name,
                    'active' => $stages->where('team_id', $x->id)->whereIn('status', ['ready', 'in_progress', 'waiting_opd', 'review'])->count(),
                    'members' => $x->workers()->count(),
                ])->filter(fn ($x) => $x['active'] > 0 || $x['members'] > 0)->values(),
                'requests' => $requests->take(8),
            ];
        })->values()->all();
    }

    /** Pemberitahuan yang masih berlaku untuk OPD: yang meminta konfirmasi dan belum dikonfirmasi tampil lebih dulu. */
    private function opdAnnouncements($u): array
    {
        return Announcement::visibleTo($u)->with(['team', 'opds' => fn ($q) => $q->where('opds.id', $u->opd_id)])
            ->whereNull('cancelled_at')
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', today()))
            ->where('created_at', '>=', now()->subDays(60))
            ->latest()->limit(10)->get()
            ->map(fn (Announcement $a) => [
                'id' => $a->id, 'title' => $a->title, 'sender' => $a->senderLabel(),
                'kind' => $a->kind, 'kind_label' => Announcement::KINDS[$a->kind] ?? $a->kind,
                'starts_on' => $a->starts_on?->toDateString(), 'ends_on' => $a->ends_on?->toDateString(),
                'pending_ack' => $a->needs_ack && ! $a->opds->first()?->pivot->acknowledged_at,
            ])
            ->sortByDesc('pending_ack')->take(4)->values()->all();
    }
}
