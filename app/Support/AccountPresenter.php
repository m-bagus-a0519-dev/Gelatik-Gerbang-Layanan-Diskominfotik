<?php

namespace App\Support;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Opd;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;

/** Data halaman Akun pengguna/Akun OPD: hanya akun yang boleh dikelola pembukanya. */
final class AccountPresenter
{
    public static function page(Request $request): array
    {
        $actor = $request->user();
        $roles = AccountAccess::manageableRoles($actor);
        $values = array_map(fn (Role $r) => $r->value, $roles);

        $q = User::with(['memberships.team', 'supervisionScopes.team', 'opd', 'capabilities'])->withCount('requests')->whereIn('role', $values)->orderBy('role')->orderBy('name');
        if ($s = $request->input('q')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")
                ->orWhereHas('opd', fn ($o) => $o->where('name', 'like', "%{$s}%")->orWhere('short', 'like', "%{$s}%")));
        }
        if (in_array($request->input('role'), $values, true)) {
            $q->where('role', $request->input('role'));
        }
        if ($team = $request->input('team')) {
            $q->whereHas('memberships', fn ($m) => $m->where('team_id', $team));
        }

        $tab = $request->input('tab');
        $opdOnly = fn ($w) => $w->where('role', Role::Opd->value);
        $pending = fn ($w) => $opdOnly($w)->whereNull('verified_at')->where('is_opd_admin', false)->where('is_active', true);
        $counts = ['pending' => $pending(User::query())->count(), 'admin' => $opdOnly(User::query())->where('is_opd_admin', true)->count()];
        match ($tab) {
            'menunggu' => $pending($q)->reorder()->latest('created_at'),
            'admin' => $opdOnly($q)->where('is_opd_admin', true),
            default => null,
        };

        $dupNip = User::whereNotNull('nip')->groupBy('nip')->havingRaw('count(*) > 1')->pluck('nip')->all();
        $internal = in_array(Role::Pegawai, $roles, true);

        return [
            'users' => $q->paginate(50)->withQueryString()->through(fn (User $u) => self::row($u) + ['nip_duplicate' => $u->nip !== null && in_array($u->nip, $dupNip, true)]),
            'roles' => array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], $roles),
            'teams' => $internal ? Team::with('parent')->orderBy('parent_id')->orderBy('name')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'full_name' => $t->fullName(), 'kind' => $t->kind, 'bidang' => $t->effectiveBidang()]) : [],
            'bidangs' => $internal ? Team::whereNull('parent_id')->whereNotNull('bidang')->distinct()->orderBy('bidang')->pluck('bidang')->values() : [],
            'opds' => Opd::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('q', 'role', 'team', 'tab'),
            'counts' => $counts,
            'onlyOpd' => AccountAccess::onlyOpd($actor),
            'canSupervision' => $actor->hasCapability(Capability::Supervision),
            // Pilihan kewenangan tambahan hanya untuk superadmin.
            'inheritable' => $actor->isSuperadmin()
                ? array_map(fn (Capability $c) => ['value' => $c->value, 'label' => $c->label(), 'description' => $c->description()], Capability::inheritable())
                : [],
        ];
    }

    private static function row(User $u): array
    {
        $scopes = $u->supervisionScopes;

        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'role_label' => $u->role->label(),
            'title' => $u->title, 'opd_id' => $u->opd_id, 'is_active' => $u->is_active,
            'memberships' => $u->memberships->sortBy('id')->map(fn ($m) => ['team_id' => $m->team_id, 'role' => $m->role])->values(),
            'supervision_mode' => $scopes->isEmpty() ? 'none' : ($scopes->contains('all_teams', true) ? 'all' : 'custom'),
            'supervision_bidangs' => $scopes->pluck('bidang')->filter()->unique()->values()->all(),
            'supervision_team_ids' => $scopes->pluck('team_id')->filter()->unique()->values()->all(),
            'supervision_label' => $u->role === Role::Pegawai ? ($u->supervisionLabel() ?: null) : null,
            'unit' => $u->opd?->name ?? ($u->membershipLabel() ?: null),
            'level' => OpdAccounts::level($u), 'nip' => $u->nip, 'phone' => $u->phone,
            'requests' => $u->role === Role::Opd ? (int) $u->requests_count : null,
            'capabilities' => $u->capabilities->map(fn ($c) => $c->capability->value)->values(),
        ];
    }
}
