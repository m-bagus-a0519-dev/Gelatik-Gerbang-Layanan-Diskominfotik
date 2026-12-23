<?php

namespace App\Http\Middleware;

use App\Enums\Capability;
use Closure;
use Illuminate\Http\Request;

/** Batasi rute menurut kewenangan: ->middleware('kewenangan:tim.kelola'). Beberapa kode = cukup punya salah satu. */
class EnsureCapability
{
    public function handle(Request $request, Closure $next, string ...$codes)
    {
        $u = $request->user();
        $ok = $u && collect($codes)->contains(fn (string $c) => $u->hasCapability(Capability::from($c)));
        abort_unless($ok, 403, 'Anda tidak punya akses ke halaman ini.');

        return $next($request);
    }
}
