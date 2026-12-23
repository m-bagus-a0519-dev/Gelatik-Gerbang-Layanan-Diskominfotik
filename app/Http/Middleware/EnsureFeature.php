<?php

namespace App\Http\Middleware;

use App\Models\FeatureSwitch;
use Closure;
use Illuminate\Http\Request;

/** Rute hanya ada bila sakelar fitur aktif: ->middleware('feature:kunci'). Sakelar nonaktif = 404. */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $key)
    {
        abort_unless(FeatureSwitch::enabled($key), 404);

        return $next($request);
    }
}
