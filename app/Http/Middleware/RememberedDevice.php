<?php

namespace App\Http\Middleware;

use App\Models\UserDevice;
use App\Support\Devices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplikasi web terpasang yang diingat 30 hari (docs/14 §7): sesi yang habis dibuka lagi dari cookie perangkat, dan
 * perangkat yang dikeluarkan dari jauh langsung keluar pada permintaan berikutnya.
 */
class RememberedDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $token = (string) $request->cookie(Devices::COOKIE, '');
        if (! Auth::check() && $token !== '') {
            $device = Devices::issuedTo($token);
            if ($device?->api_key_id === null && Devices::usable($device, $token)) {
                Auth::login($device->user);
                $session->put('perangkat_id', $device->id);
                Devices::touch($device);
            } else {
                Cookie::queue(Cookie::forget(Devices::COOKIE));
            }
        } elseif (Auth::check() && $id = $session->get('perangkat_id')) {
            $device = UserDevice::where('user_id', Auth::id())->find($id);
            if (! $device) {
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();
                Cookie::queue(Cookie::forget(Devices::COOKIE));

                return redirect('/login')->with('error', 'Perangkat ini sudah dikeluarkan. Silakan masuk lagi.');
            }
            Devices::touch($device);
        }

        return $next($request);
    }
}
