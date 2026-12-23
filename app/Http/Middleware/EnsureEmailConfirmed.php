<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;

/** Pendaftar OPD yang belum mengonfirmasi email hanya melihat halaman konfirmasi (docs/18 §1). */
class EnsureEmailConfirmed
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && $u->role === Role::Opd && ! $u->email_verified_at) {
            return redirect('/konfirmasi-email');
        }

        return $next($request);
    }
}
