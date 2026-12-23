<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Batasi route untuk peran tertentu. Superadmin selalu lolos kecuali route khusus OPD. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $u = $request->user();
        abort_unless($u && $u->is_active, 403);
        $role = $u->role->value;
        if (in_array($role, $roles, true) || ($role === 'superadmin' && ! in_array('opd', $roles, true))) {
            return $next($request);
        }
        abort(403, 'Anda tidak punya akses ke halaman ini.');
    }
}
