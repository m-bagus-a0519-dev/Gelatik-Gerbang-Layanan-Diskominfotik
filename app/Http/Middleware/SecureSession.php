<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengaman sesi (temuan uji UA-4 dan UA-11): akun yang dinonaktifkan langsung dikeluarkan pada permintaan berikutnya,
 * dan halaman untuk pengguna yang sudah masuk tidak disimpan peramban (tombol Back setelah keluar tidak menampilkan
 * halaman lama).
 */
class SecureSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && ! $u->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('error', 'Akun Anda dinonaktifkan. Hubungi admin website.');
        }
        $response = $next($request);
        if ($u) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
