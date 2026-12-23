<?php

namespace Modules\Aplikasi\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Integration\ApiKeys;
use App\Models\Activity;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Access;
use App\Support\Branding;
use App\Support\Devices;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Masuk, penyegaran token, dan keluar untuk aplikasi (docs/22 §3). Token akses 1 jam; token penyegar 30 hari dan berganti tiap dipakai. */
class SessionController extends Controller
{
    private const ACCESS_MINUTES = 60;

    private const MAX_TRIES = 5;

    public function info(Request $request)
    {
        $key = $request->attributes->get('kunci');

        return ['portal' => Branding::data(), 'aplikasi' => $key->name, 'paket' => $key->packages, 'versi_minimum' => $key->min_version, 'batas_unggah_kb' => Uploads::maxKb()];
    }

    public function login(Request $request)
    {
        $key = $request->attributes->get('kunci');
        $d = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'perangkat' => 'required|string|max:100', 'versi' => 'nullable|string|max:30']);
        $email = mb_strtolower(trim($d['email']));
        $lock = 'masuk-aplikasi:'.sha1($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($lock, self::MAX_TRIES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($lock) / 60);

            return response()->json(['message' => "Terlalu banyak percobaan. Coba lagi {$minutes} menit lagi."], 429);
        }
        $u = User::where('email', $email)->first();
        // Hash::check tetap dijalankan saat akun tidak ada, supaya lama jawabannya tidak membocorkan email terdaftar.
        $valid = Hash::check($d['password'], $u?->password ?? '$2y$12$'.str_repeat('x', 53));
        if (! $u || ! $valid || ! $u->is_active) {
            RateLimiter::hit($lock, 900);

            return response()->json(['message' => 'Email atau kata sandi salah.'], 422);
        }
        if ($u->opd_id !== null && $u->email_verified_at === null) {
            return response()->json(['message' => 'Konfirmasi email Anda dulu lewat tautan yang kami kirim.', 'kode' => 'konfirmasi_email'], 403);
        }
        RateLimiter::clear($lock);
        [$device, $refresh] = Devices::create($u, $d['perangkat'], $key, $d['versi'] ?? null);
        Auth::guard('web')->setUser($u);
        Activity::log(null, 'login', "{$u->name} masuk lewat {$key->name}.", true);
        ApiKeys::record('aplikasi', 'masuk', $key, $u);

        return $this->tokens($device, $refresh) + ['pengguna' => $this->profile($u)];
    }

    /** Token penyegar yang sudah pernah dipakai muncul lagi = mungkin dicuri: perangkat itu langsung dikeluarkan. */
    public function refresh(Request $request)
    {
        $key = $request->attributes->get('kunci');
        $token = (string) $request->validate(['refresh_token' => 'required|string|max:200'])['refresh_token'];
        $device = Devices::issuedTo($token);
        if (! $device || $device->api_key_id !== $key->id || ! Devices::usable($device, $token)) {
            if ($device && $device->api_key_id === $key->id && $device->expires_at->isFuture()) {
                Activity::log(null, 'device_revoked', "Perangkat {$device->name} milik {$device->user?->name} dikeluarkan: token lama dipakai ulang.", true);
                $device->delete();
            }

            return response()->json(['message' => 'Sesi berakhir. Silakan masuk lagi.', 'kode' => 'masuk'], 401);
        }
        Devices::touch($device);

        return $this->tokens($device, Devices::rotate($device));
    }

    public function me(Request $request)
    {
        return ['pengguna' => $this->profile($request->user()), 'menu' => Access::nav($request->user()), 'notifikasi_baru' => $request->user()->unreadNotifications()->count()];
    }

    public function logout(Request $request)
    {
        $request->attributes->get('perangkat')->delete();

        return ['message' => 'Anda sudah keluar.'];
    }

    private function tokens(UserDevice $device, string $refresh): array
    {
        $access = Str::random(64);
        $device->update(['access_hash' => hash('sha256', $access), 'access_expires_at' => now()->addMinutes(self::ACCESS_MINUTES)]);

        return ['access_token' => $access, 'berlaku_detik' => self::ACCESS_MINUTES * 60, 'refresh_token' => $refresh, 'perangkat_id' => $device->id];
    }

    private function profile(User $u): array
    {
        return ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'peran' => $u->role->value, 'peran_label' => $u->role->label(),
            'opd' => $u->opd?->only(['id', 'name', 'short']), 'tim' => $u->memberships()->with('team')->get()->map(fn ($m) => ['id' => $m->team_id, 'nama' => $m->team->name, 'peran' => $m->role])->values()];
    }
}
