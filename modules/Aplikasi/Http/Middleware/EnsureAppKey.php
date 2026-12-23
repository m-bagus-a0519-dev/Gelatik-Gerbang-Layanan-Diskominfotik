<?php

namespace Modules\Aplikasi\Http\Middleware;

use App\Integration\ApiKeys;
use App\Models\Activity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

/** Periksa kunci aplikasi di header X-Kunci-Aplikasi dan versi minimumnya. Kunci saja tidak membuka data apa pun. */
class EnsureAppKey
{
    public function handle(Request $request, Closure $next)
    {
        $key = ApiKeys::check($request, 'aplikasi', (string) $request->header('X-Kunci-Aplikasi'), false);
        if (is_array($key)) {
            return response()->json(['message' => $key[1]], $key[0]);
        }
        $version = (string) $request->header('X-Versi-Aplikasi');
        if ($key->min_version && $version !== '' && version_compare($version, $key->min_version, '<')) {
            return response()->json(['message' => 'Versi aplikasi ini sudah tidak didukung. Perbarui aplikasi Anda.', 'kode' => 'perbarui'], 426);
        }
        // Kode web memakai sesi untuk pesan sekali tampil; di sini sesinya hanya hidup selama satu permintaan.
        $session = new Store('aplikasi', new ArraySessionHandler(10));
        $session->start();
        $request->setLaravelSession($session);
        app('redirect')->setSession($session);
        app()->instance('session.store', $session);
        $request->attributes->set('kunci', $key);
        Activity::$via = $key->name;
        try {
            return $next($request);
        } finally {
            Activity::$via = null;
        }
    }
}
