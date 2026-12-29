<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tim dan sub-tim beserta anggotanya dan dasar SK. Admin website dan superadmin mengubah tim; koordinator tim
 * (juga admin website/superadmin) menunjuk pengelola paket. Keanggotaan diatur di halaman Akun pengguna.
 */
class TeamController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->hasRole(Role::Superadmin, Role::AdminWeb, Role::Pimpinan) || $u->isCoordinator() || $u->isSupervisor(), 403);
        $seeAll = $u->hasRole(Role::Superadmin, Role::AdminWeb, Role::Pimpinan) || $u->hasAllTeamSupervision();
        $visibleIds = $seeAll ? [] : $u->visibleTeamIds();

        $teams = Team::with(['children.members', 'children.packages', 'children.parent', 'members', 'packages'])
            ->whereNull('parent_id')
            ->when(! $seeAll, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', $visibleIds ?: [0])
                ->orWhereHas('children', fn ($c) => $c->whereIn('id', $visibleIds ?: [0]))))
            ->orderByRaw("kind = 'verifikasi' desc")
            ->orderBy('name')
            ->get();

        $row = fn (Team $t) => [
            'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'kind' => $t->kind, 'bidang' => $t->effectiveBidang(),
            'color' => $t->color, 'description' => $t->description,
            'parent_id' => $t->parent_id, 'sk_number' => $t->sk_number, 'sk_date' => $t->sk_date?->toDateString(),
            'members' => $t->members->sortBy(fn ($m) => [$m->pivot->role === 'koordinator' ? 0 : 1, $m->name])
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'active' => $m->is_active, 'role' => $m->pivot->role, 'is_package_manager' => (bool) $m->pivot->is_package_manager])->values(),
            'packages' => $t->packages->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'can_assign_managers' => self::canAssignManagers($u, $t),
        ];

        $bidangs = $teams->pluck('bidang')->filter()->unique()->sort()->values();

        return Inertia::render('Teams/Index', [
            'teams' => $teams->map(fn ($t) => $row($t) + [
                'children' => $t->children
                    ->when(! $seeAll && ! in_array($t->id, $visibleIds, true), fn ($c) => $c->whereIn('id', $visibleIds))
                    ->sortBy('name')->map($row)->values(),
            ])->values(),
            'bidangs' => $bidangs,
            'canManage' => $u->hasCapability(Capability::Teams),
        ]);
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        $t = Team::create($d);
        Activity::log(null, 'team_created', "{$t->name} dibuat.", true);

        return back()->with('success', 'Tim ditambahkan.');
    }

    public function update(Request $request, Team $team)
    {
        $team->update($this->validated($request, $team));
        Activity::log(null, 'team_updated', "{$team->name} diperbarui".($team->wasChanged() ? " (".implode(", ", array_keys(array_diff_key($team->getChanges(), ["updated_at" => 1]))).")" : "").".", true);

        return back()->with('success', 'Tim diperbarui.');
    }

    /**
     * Tunjuk pengelola paket unit ini. Kosong = semua anggota setara mengelola paket (bawaan).
     * Hanya koordinator tim itu (atau tim induknya), admin website, atau superadmin.
     */
    public function packageManagers(Request $request, Team $team)
    {
        abort_unless(self::canAssignManagers($request->user(), $team), 403);
        $d = $request->validate(['user_ids' => 'array', 'user_ids.*' => 'integer']);
        $ids = collect($d['user_ids'] ?? [])->map(fn ($id) => (int) $id);
        $team->memberships()->where('role', 'anggota')->update(['is_package_manager' => false]);
        $team->memberships()->where('role', 'anggota')->whereIn('user_id', $ids)->update(['is_package_manager' => true]);
        $names = $team->members()->wherePivot('is_package_manager', true)->pluck('name')->implode(', ');
        Activity::log(null, 'package_managers', "Pengelola tugas tim {$team->name}: ".($names ?: 'semua anggota (tidak ada yang ditunjuk)').'.', true);

        return back()->with('success', $names ? "Pengelola tugas tim: {$names}." : 'Semua anggota kembali boleh mengelola tugas tim.');
    }

    public static function canAssignManagers($u, Team $t): bool
    {
        return $u->hasCapability(Capability::Teams)
            || $u->memberships()->where('role', 'koordinator')->whereIn('team_id', array_filter([$t->id, $t->parent_id]))->exists();
    }

    private function validated(Request $request, ?Team $team = null): array
    {
        $d = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('teams', 'code')->ignore($team?->id)],
            'name' => 'required|string|max:200',
            'bidang' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:1000',
            'color' => 'required|in:sky,violet,amber,emerald,teal,rose,indigo,slate',
            'parent_id' => 'nullable|exists:teams,id',
            'sk_number' => 'nullable|string|max:120',
            'sk_date' => 'nullable|date',
        ]);
        if (! empty($d['parent_id'])) {
            if (Team::find($d['parent_id'])->parent_id) {
                abort(422, 'Sub-tim hanya satu tingkat.');
            }
            // Sub-tim selalu mewarisi bidang induknya.
            $d['bidang'] = null;
        } else {
            $d['bidang'] = isset($d['bidang']) && trim($d['bidang']) !== '' ? trim($d['bidang']) : null;
        }
        $d['code'] = strtoupper($d['code']);

        return $d;
    }
}
