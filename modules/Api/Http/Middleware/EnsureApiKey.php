<?php

namespace Modules\Api\Http\Middleware;

use App\Integration\ApiKeys;
use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Modules\Api\Support\Webhooks;

/** Periksa kunci dan tingkat izin: ->middleware('kunci:3'). Setiap panggilan dicatat, termasuk yang ditolak karena tingkat. */
class EnsureApiKey
{
    public function handle(Request $request, Closure $next, string $level)
    {
        $key = ApiKeys::check($request, 'layanan');
        if (is_array($key)) {
            return response()->json(['message' => $key[1]], $key[0]);
        }
        $request->attributes->set('kunci', $key);
        $response = $key->level < (int) $level
            ? response()->json(['message' => "Kunci ini tingkat {$key->level}; tindakan ini butuh tingkat {$level}: ".lcfirst(ApiKey::LEVELS[(int) $level][0]).'.'], 403)
            : $next($request);
        ApiKeys::record('layanan', $request->method().' '.$request->path(), $key, null, $request->attributes->get('permohonan'), (int) $level, $response->getStatusCode());
        Webhooks::later(); // ikut mengirim ulang kabar yang tertunda bila penjadwal server belum dipasang

        return $response;
    }
}
