<?php

namespace App\Http\Middleware;

use App\Models\UserDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aksi penting dari perangkat yang diingat dan lama tidak dipakai meminta kata sandi dulu (docs/14 §7, docs/22 §3.7).
 * Isian formulir tidak hilang: halaman menampilkan dialog kata sandi, lalu pengguna menekan kirim sekali lagi.
 */
class EnsureRecentPassword
{
    /** Tindakan tahap yang mengubah hasil kerja; tindakan ringan (mulai, pesan, tunjuk) tidak ditanya. */
    private const STAGE_ACTIONS = ['complete', 'consolidate'];

    public function handle(Request $request, Closure $next): Response
    {
        $action = $request->route('action');
        $id = $request->attributes->get('perangkat')?->id ?? $request->session()->get('perangkat_id');
        if (! $id || ($action !== null && ! in_array($action, self::STAGE_ACTIONS, true)) || ! UserDevice::whereKey($id)->where('needs_password', true)->exists()) {
            return $next($request);
        }

        return back()->withErrors(['butuh_sandi' => 'Anda lama tidak aktif. Masukkan kata sandi untuk melanjutkan.']);
    }
}
