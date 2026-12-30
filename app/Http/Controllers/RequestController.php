<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\SubmitServiceRequest;
use App\Integration\Intakes;
use App\Models\Activity;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Support\Access;
use App\Support\ApplyFormPresenter;
use App\Support\OnBehalf;
use App\Support\RequestExport;
use App\Support\RequestPresenter;
use App\Support\StageStats;
use App\Workflow\TicketNumber;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Daftar, detail, pengajuan, dan pembatalan permohonan. Logika alur ada di WorkflowEngine. */
class RequestController extends Controller
{
    public function __construct(private WorkflowEngine $engine) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $mine = $u->is_opd_admin && $request->input('pemohon') === 'saya';
        $base = ServiceRequest::visibleTo($u)->when($mine, fn ($q) => $q->where('user_id', $u->id));
        $defaultTab = match (true) {
            $u->role === Role::Opd => 'semua',
            $u->isWorker() => 'tindakan',
            $u->isSupervisor() => 'pengawasan',
            $u->isCoordinator() => 'tim',
            default => 'tindakan',
        };
        $tab = $request->input('tab', $defaultTab);
        $status = $request->input('status');
        $sort = $request->input('sort', 'updated');
        $teamId = $request->input('team');
        $lingkup = $request->input('lingkup');

        $applyTab = function ($query, string $t) use ($u, $status) {
            if ($t === 'tindakan') {
                if ($u->isWorker()) {
                    $query->whereHas('stages', fn ($s) => DashboardController::myWork($s, $u)->whereIn('status', ['ready', 'in_progress', 'waiting_opd', 'review']));
                } elseif ($u->role === Role::Opd) {
                    $query->whereHas('cards', fn ($c) => $c->where('kind', 'request')->where('status', 'open'));
                } else {
                    $query->whereNotIn('status', ServiceRequest::CLOSED);
                }
            } elseif ($t === 'tim') {
                $scopeIds = $u->teamScopeIds();
                $query->whereNotIn('status', ServiceRequest::CLOSED)
                    ->whereHas('stages', fn ($s) => $s->whereIn('team_id', $scopeIds ?: [0])
                        ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $scopeIds ?: [0])));
            } elseif ($t === 'pengawasan') {
                // Bila status=selesai dipilih dari kartu KPI Pengawas, tetap tampilkan yang selesai dalam lingkup.
                if ($status !== 'selesai') {
                    $query->whereNotIn('status', ServiceRequest::CLOSED);
                }
                if (! $u->hasAllTeamSupervision()) {
                    $supIds = $u->supervisedTeamIds();
                    $query->whereHas('stages', fn ($s) => $s->whereIn('team_id', $supIds ?: [0])
                        ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $supIds ?: [0])));
                }
            } elseif ($t === 'berjalan') {
                $query->whereNotIn('status', ServiceRequest::CLOSED);
            } elseif ($t === 'selesai') {
                $query->whereIn('status', ServiceRequest::CLOSED);
            }

            return $query;
        };

        $q = $applyTab((clone $base)->with(['service', 'opd', 'user', 'phases', 'stages.team', 'stages.assignee', 'version']), $tab);

        if ($s = $request->input('q')) {
            $q->where(fn ($w) => $w->whereLike('title', "%{$s}%")
                ->orWhereLike('ticket_no', "%{$s}%")
                ->orWhereHas('opd', fn ($o) => $o->whereLike('name', "%{$s}%")->orWhereLike('short', "%{$s}%")));
        }
        if ($status === 'menunggu_opd') {
            ServiceRequest::scopeWaitingOpd($q);
        } elseif ($status === 'berjalan') {
            $q->whereNotIn('status', ServiceRequest::CLOSED);
        } elseif ($status === 'tertahan') {
            $stalledIds = StageStats::stalled((clone $q)->setEagerLoads([])->with(['service', 'version', 'stages'])->orderBy('id'))->pluck('id')->all();
            $q->whereIn('id', $stalledIds ?: [0]);
        } elseif ($status) {
            $q->where('status', $status);
        }
        if ($svc = $request->input('service')) {
            $q->where('service_id', $svc);
        }
        $channel = $request->input('jalur');
        if (is_string($channel) && isset(ServiceRequest::CHANNELS[$channel])) {
            $q->where('channel', $channel);
        } else {
            $channel = null;
        }
        $activeTeamName = null;
        if ($teamId && is_numeric($teamId)) {
            $team = Team::with('children:id,parent_id')->find((int) $teamId);
            if ($team) {
                $activeTeamName = $team->name;
                $tIds = array_merge([$team->id], $team->children->pluck('id')->all());
                $q->whereHas('stages', fn ($s) => $s->whereIn('team_id', $tIds)
                    ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $tIds)));
            }
        }
        if ($lingkup && is_string($lingkup) && $lingkup !== 'all') {
            $roots = Team::with('children:id,parent_id')->whereNull('parent_id')->where('bidang', $lingkup)->get();
            $bIds = $roots->flatMap(fn (Team $t) => array_merge([$t->id], $t->children->pluck('id')->all()))->unique()->values()->all();
            $q->whereHas('stages', fn ($s) => $s->whereIn('team_id', $bIds ?: [0])
                ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $bIds ?: [0])));
        }

        if ($sort === 'oldest') {
            $q->oldest('updated_at');
        } elseif ($sort === 'newest') {
            $q->latest('submitted_at');
        } else {
            $q->latest('updated_at');
        }

        $tabCounts = [
            'tindakan' => $applyTab(clone $base, 'tindakan')->count(),
            'tim' => ($u->isWorker() || $u->isCoordinator()) ? $applyTab(clone $base, 'tim')->count() : 0,
            'pengawasan' => $u->isSupervisor() ? $applyTab(clone $base, 'pengawasan')->count() : 0,
            'berjalan' => $u->role === Role::Opd ? $applyTab(clone $base, 'berjalan')->count() : 0,
        ];

        $reach = Access::inquiryReach($u);

        return Inertia::render('Requests/Index', [
            'requests' => $q->paginate(15)->withQueryString()->through(fn ($r) => RequestPresenter::summary($r, $u, $reach)),
            'filters' => [
                'tab' => $tab,
                'q' => $request->input('q'),
                'status' => $status,
                'service' => $request->input('service'),
                'team' => $teamId ? (string) $teamId : null,
                'team_name' => $activeTeamName,
                'lingkup' => $lingkup && $lingkup !== 'all' ? $lingkup : null,
                'sort' => $sort,
                'pemohon' => $mine ? 'saya' : null,
                'jalur' => $channel,
            ],
            'channels' => ServiceRequest::CHANNELS,
            'canEnterLetter' => OnBehalf::canEnterNow($u),
            'tabCounts' => $tabCounts,
            'services' => Service::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhereHas('requests'))->orderBy('name')->get(['id', 'name', 'deleted_at'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name.($s->trashed() ? ' (terhapus)' : '')]),
            'statuses' => ServiceRequest::STATUS_LABELS + [
                'berjalan' => 'Semua berjalan',
                'tertahan' => 'Tertahan (lewat batas)',
                'menunggu_opd' => 'Menunggu OPD (semua)',
            ],
        ]);
    }

    public function show(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless(Access::canView($request->user(), $serviceRequest), 403);

        return Inertia::render('Requests/Show', RequestPresenter::detail($serviceRequest, $request->user()));
    }

    /** Satu ZIP berisi ringkasan, lampiran, dan hasil resmi, sesuai hak pengunduh (lihat RequestExport). */
    public function export(Request $request, ServiceRequest $serviceRequest)
    {
        $u = $request->user();
        abort_unless(Access::canView($u, $serviceRequest), 403);
        abort_if($serviceRequest->status === 'draft', 404);
        $path = RequestExport::build($serviceRequest, $u);
        Activity::log($serviceRequest, 'export', "{$u->name} ({$u->role->label()}) mengunduh paket dokumen permohonan.", true);

        return response()->download($path, RequestExport::filename($serviceRequest), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function catalog()
    {
        return Inertia::render('Portal/Catalog', ['services' => ApplyFormPresenter::catalog()]);
    }

    /** Formulir pengajuan: item yang bisa dipilih + kartu pengajuan fase pertama. */
    public function apply(Service $service)
    {
        abort_if((bool) $service->closedMessage(), 404, (string) $service->closedMessage());

        $intake = Intakes::forForm(request()->user(), $service, request('titipan'));

        return Inertia::render('Portal/Apply', ApplyFormPresenter::form($service, request()->user()) + ['intake' => $intake ? Intakes::prefill($intake) : null]);
    }

    public function submit(SubmitServiceRequest $request, Service $service)
    {
        $u = $request->user();
        $r = TicketNumber::transaction(function () use ($request, $service, $u) {
            $r = ServiceRequest::create([
                'service_id' => $service->id, 'service_version_id' => $service->active_version_id,
                'opd_id' => $u->opd_id, 'user_id' => $u->id, 'title' => $request->input('title'),
            ]);
            $this->engine->submit($r, $request->input('items', []), $request->input('cards', []), $request->submissionFiles());
            if ($i = $request->intake()) {
                Intakes::submitted($i, $r);
            }

            return $r;
        });

        return redirect("/permohonan/{$r->id}")->with('success', "Permohonan terkirim dengan nomor {$r->fresh()->ticket_no}.");
    }

    public function cancel(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless(Access::isOpdOf($request->user(), $serviceRequest) || $request->user()->isSuperadmin() || $request->user()->isVerifier(), 403);
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $this->engine->cancel($serviceRequest, $data['reason']);

        return back()->with('success', 'Permohonan dibatalkan.');
    }
}
