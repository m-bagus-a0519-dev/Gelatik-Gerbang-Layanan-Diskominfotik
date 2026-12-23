<?php

namespace Modules\Aplikasi\Http\Middleware;

use App\Integration\ApiKeys;
use App\Models\UserDevice;
use App\Support\Devices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/** Periksa token akses pengguna (Authorization: Bearer). Token hanya berlaku bersama kunci aplikasi yang menerbitkannya. */
class EnsureAppUser
{
    public function handle(Request $request, Closure $next)
    {
        $key = $request->attributes->get('kunci');
        $token = (string) $request->bearerToken();
        $device = $token === '' ? null : UserDevice::with('user')->where('api_key_id', $key->id)->where('access_hash', hash('sha256', $token))->first();
        if (! $device || ! $device->user?->is_active || $device->access_expires_at->isPast()) {
            return response()->json(['message' => $device ? 'Token akses habis. Segarkan token.' : 'Silakan masuk.', 'kode' => $device?->user?->is_active ? 'token_habis' : 'masuk'], 401);
        }
        if (! RateLimiter::attempt("perangkat:{$device->id}", $key->rate_per_minute, fn () => true, 60)) {
            return response()->json(['message' => "Batas {$key->rate_per_minute} panggilan per menit terlewati."], 429);
        }
        Devices::touch($device);
        Auth::guard('web')->setUser($device->user);
        $request->setUserResolver(fn () => $device->user);
        $request->attributes->set('perangkat', $device);
        $response = $next($request);
        if (! $request->isMethodSafe()) {
            ApiKeys::record('aplikasi', $request->method().' '.$request->path(), $key, $device->user, status: $response->getStatusCode());
        }

        return $response;
    }
}
