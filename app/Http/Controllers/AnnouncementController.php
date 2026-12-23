<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Opd;
use App\Models\Team;
use App\Models\User;
use App\Support\OpdAccounts;
use App\Notifications\PortalNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Pemberitahuan kegiatan atas inisiatif dinas: tim mengabari OPD (mis. pemindaian keamanan, pemeliharaan server),
 * OPD menandai "sudah diterima" bila diminta. Bukan permohonan, jadi tidak membuat tahap atau hasil resmi.
 * Fitur inti (tanpa sakelar); lingkupnya masih dibahas di rapat.
 */
class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $isOpd = $u->role === Role::Opd;
        $tab = $request->input('tab', $isOpd ? 'semua' : (Announcement::canSend($u) && $u->teamScopeIds() ? 'tim' : 'semua'));

        $q = Announcement::visibleTo($u)->with(['team', 'creator', 'opds'])->latest();
        if (! $isOpd && $tab === 'tim') {
            $q->where(fn ($w) => $w->where('created_by', $u->id)->orWhereIn('team_id', $u->teamScopeIds() ?: [0]));
        }
        if ($tab === 'aktif') {
            $q->whereNull('cancelled_at')->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', today()));
        }

        return Inertia::render('Announcements/Index', [
            'items' => $q->paginate(15)->withQueryString()->through(fn (Announcement $a) => $this->row($a, $u)),
            'filters' => ['tab' => $tab],
            'canSend' => Announcement::canSend($u),
            'kinds' => collect(Announcement::KINDS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'opds' => $isOpd ? [] : Opd::orderBy('name')->get(['id', 'name', 'short']),
            // Tim yang boleh dipakai sebagai pengirim: tim tempat ia anggota atau koordinator. Kosong = atas nama instansi.
            'senderTeams' => $isOpd || $u->hasRole(Role::AdminWeb, Role::Superadmin) ? [] : Team::whereIn('id', $u->teamScopeIds())->orderBy('name')->get(['id', 'name']),
            'sender' => $u->primaryTeam()?->name,
        ]);
    }

    public function show(Request $request, Announcement $announcement)
    {
        $u = $request->user();
        abort_unless(Announcement::visibleTo($u)->whereKey($announcement->id)->exists(), 403);
        $announcement->load(['team', 'creator', 'opds']);
        $ackers = User::whereIn('id', $announcement->opds->pluck('pivot.acknowledged_by')->filter())->pluck('name', 'id');

        return Inertia::render('Announcements/Show', [
            'item' => $this->row($announcement, $u) + [
                'body' => $announcement->body,
                'cancel_reason' => $announcement->cancel_reason,
                'can_cancel' => $announcement->canCancel($u),
                // OPD hanya melihat status OPD-nya sendiri, tidak melihat OPD lain yang ikut dikabari.
                'targets' => $u->role === Role::Opd ? [] : $announcement->opds->sortBy('name')->map(fn ($o) => [
                    'id' => $o->id, 'name' => $o->name, 'short' => $o->short,
                    'acknowledged_at' => $o->pivot->acknowledged_at ? Carbon::parse($o->pivot->acknowledged_at)->toIso8601String() : null,
                    'acknowledged_by' => $ackers[$o->pivot->acknowledged_by] ?? null,
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $u = $request->user();
        abort_unless(Announcement::canSend($u), 403);
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Announcement::KINDS))],
            'title' => 'required|string|max:200',
            'body' => 'required|string|max:4000',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'needs_ack' => 'boolean',
            'team_id' => ['nullable', 'integer', Rule::in($u->teamScopeIds())],
            'all_opds' => 'boolean',
            'opd_ids' => 'exclude_if:all_opds,true|required|array|min:1',
            'opd_ids.*' => 'integer|exists:opds,id',
        ], [
            'opd_ids.required' => 'Pilih minimal satu OPD, atau centang "Semua OPD".',
        ]);
        $opdIds = ($d['all_opds'] ?? false) ? Opd::pluck('id')->all() : array_values(array_unique($d['opd_ids']));

        $a = DB::transaction(function () use ($u, $d, $opdIds) {
            $a = Announcement::create([
                // Admin website dan superadmin tidak punya tim: pengirim tampil sebagai nama instansi.
                'team_id' => $u->hasRole(Role::AdminWeb, Role::Superadmin) ? null : ($d['team_id'] ?? $u->primaryTeam()?->id ?? ($u->teamScopeIds()[0] ?? null)),
                'created_by' => $u->id,
                'kind' => $d['kind'], 'title' => $d['title'], 'body' => $d['body'],
                'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null,
                'needs_ack' => $d['needs_ack'] ?? false,
            ]);
            $a->opds()->attach($opdIds);

            return $a;
        });
        $a->load('team');

        $this->notifyOpds($a, $opdIds, "Pemberitahuan: {$a->title}", $a->senderLabel().' · '.Announcement::KINDS[$a->kind].$this->period($a), $a->kind === 'tindak_lanjut' ? 'warning' : 'info');
        Activity::log(null, 'announcement', "Pemberitahuan \"{$a->title}\" dikirim oleh {$u->name} ke ".count($opdIds).' OPD.', true, ['announcement_id' => $a->id]);

        return redirect("/pemberitahuan/{$a->id}")->with('success', 'Pemberitahuan terkirim ke '.count($opdIds).' OPD.');
    }

    /** OPD menandai pemberitahuan sudah diterima. */
    public function acknowledge(Request $request, Announcement $announcement)
    {
        $u = $request->user();
        abort_unless(OpdAccounts::readsAnnouncements($u) && ! $announcement->isCancelled(), 403);
        $target = $announcement->opds()->where('opds.id', $u->opd_id)->first();
        abort_unless($target, 403);
        if (! $target->pivot->acknowledged_at) {
            $announcement->opds()->updateExistingPivot($u->opd_id, ['acknowledged_at' => now(), 'acknowledged_by' => $u->id]);
            Activity::log(null, 'announcement_ack', "{$u->name} ({$target->name}) menandai pemberitahuan \"{$announcement->title}\" sudah diterima.", true, ['announcement_id' => $announcement->id]);
        }

        return back()->with('success', 'Terima kasih. Tim pengirim bisa melihat bahwa pemberitahuan sudah diterima.');
    }

    public function cancel(Request $request, Announcement $announcement)
    {
        $u = $request->user();
        abort_unless($announcement->canCancel($u), 403);
        $d = $request->validate(['reason' => 'required|string|max:500']);
        $announcement->update(['cancelled_at' => now(), 'cancel_reason' => $d['reason']]);
        $who = $u->isSuperadmin() && $u->id !== $announcement->created_by ? "superadmin {$u->name}" : $u->name;

        $this->notifyOpds($announcement, $announcement->opds()->pluck('opds.id')->all(), "Dibatalkan: {$announcement->title}", $d['reason'], 'warning');
        Activity::log(null, 'announcement_cancel', "Pemberitahuan \"{$announcement->title}\" dibatalkan oleh {$who}.", true, ['announcement_id' => $announcement->id]);

        return back()->with('success', 'Pemberitahuan dibatalkan dan OPD sudah dikabari.');
    }

    private function row(Announcement $a, User $u): array
    {
        $mine = $u->role === Role::Opd ? $a->opds->firstWhere('id', $u->opd_id) : null;

        return [
            'id' => $a->id, 'kind' => $a->kind, 'kind_label' => Announcement::KINDS[$a->kind] ?? $a->kind,
            'title' => $a->title, 'sender' => $a->senderLabel(),
            // Nama pembuat hanya untuk peran internal; OPD melihat nama tim pengirim.
            'created_by' => $u->role === Role::Opd ? null : $a->creator?->name,
            'starts_on' => $a->starts_on?->toDateString(), 'ends_on' => $a->ends_on?->toDateString(),
            'needs_ack' => $a->needs_ack, 'cancelled' => $a->isCancelled(),
            'created_at' => $a->created_at->toIso8601String(),
            'target_count' => $u->role === Role::Opd ? null : $a->opds->count(),
            'ack_count' => $u->role === Role::Opd ? null : $a->opds->whereNotNull('pivot.acknowledged_at')->count(),
            'acknowledged' => $mine ? (bool) $mine->pivot->acknowledged_at : null,
            'can_ack' => $mine && $a->needs_ack && ! $mine->pivot->acknowledged_at && ! $a->isCancelled(),
        ];
    }

    private function period(Announcement $a): string
    {
        if (! $a->starts_on) {
            return '';
        }
        $f = fn ($d) => $d->locale('id')->translatedFormat('j M Y');

        return ' · '.($a->ends_on && ! $a->ends_on->equalTo($a->starts_on) ? $f($a->starts_on).' s.d. '.$f($a->ends_on) : $f($a->starts_on));
    }

    private function notifyOpds(Announcement $a, array $opdIds, string $title, string $body, string $tone): void
    {
        $users = User::whereIn('opd_id', $opdIds)->where('role', Role::Opd->value)->where('is_active', true)->get()->filter(OpdAccounts::readsAnnouncements(...));
        if ($users->isNotEmpty()) {
            Notification::send($users, new PortalNotification($title, $body, "/pemberitahuan/{$a->id}", $tone, 'Pemberitahuan dari dinas'));
        }
    }
}
