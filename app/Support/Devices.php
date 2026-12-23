<?php

namespace App\Support;

use App\Models\ApiKey;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Perangkat yang tetap masuk 30 hari (docs/14 §7, docs/22 §3): membuat, mengenali, dan mengeluarkan perangkat.
 * Yang disimpan hanya hash tokennya. Tidak aktif lebih dari 12 jam = aksi penting meminta kata sandi lagi.
 */
final class Devices
{
    public const COOKIE = 'perangkat';

    public const DAYS = 30;

    public const IDLE_HOURS = 12;

    /** @return array{0: UserDevice, 1: string} perangkat dan token aslinya (hanya tersedia di sini) */
    public static function create(User $user, string $name, ?ApiKey $key = null, ?string $version = null): array
    {
        $device = UserDevice::create(['user_id' => $user->id, 'api_key_id' => $key?->id, 'name' => Str::limit($name, 117), 'app_version' => $version,
            'token_hash' => hash('sha256', Str::random(60)), 'last_seen_at' => now(), 'expires_at' => now()->addDays(self::DAYS)]);

        return [$device, self::rotate($device)];
    }

    /** Ganti token perangkat. Token lama langsung tidak berlaku. */
    public static function rotate(UserDevice $device): string
    {
        $body = $device->id.'.'.Str::random(48);
        $token = $body.'.'.self::sign($body);
        $device->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::DAYS)]);

        return $token;
    }

    /** Perangkat pemilik token yang pernah diterbitkan portal, walau tokennya sudah diganti. Null bila tokennya palsu. */
    public static function issuedTo(string $token): ?UserDevice
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || ! hash_equals(self::sign("{$parts[0]}.{$parts[1]}"), $parts[2])) {
            return null;
        }

        return UserDevice::with('user')->find((int) $parts[0]);
    }

    public static function usable(?UserDevice $d, string $token): bool
    {
        return $d && $d->expires_at->isFuture() && $d->user?->is_active && hash_equals($d->token_hash, hash('sha256', $token));
    }

    /** Catat aktivitas, paling sering sekali per 5 menit; lewat 12 jam, aksi penting meminta kata sandi. */
    public static function touch(UserDevice $d): void
    {
        $idle = $d->last_seen_at->lt(now()->subHours(self::IDLE_HOURS));
        if ($idle || $d->last_seen_at->lt(now()->subMinutes(5))) {
            $d->update(['last_seen_at' => now()] + ($idle ? ['needs_password' => true] : []));
        }
    }

    /** Masuk dari aplikasi web terpasang: ingat perangkat ini. */
    public static function rememberWeb(Request $request, User $user): void
    {
        [$device, $token] = self::create($user, self::nameFrom($request->userAgent()));
        $request->session()->put('perangkat_id', $device->id);
        Cookie::queue(self::cookie($token));
    }

    public static function cookie(string $token)
    {
        return Cookie::make(self::COOKIE, $token, self::DAYS * 1440, null, null, null, true, false, 'lax');
    }

    /** Keluarkan semua perangkat satu akun, kecuali yang sedang dipakai (bila disebut). Notifikasinya ikut berhenti. */
    public static function revokeAll(User $user, ?int $exceptId = null): int
    {
        PushSubscription::where('user_id', $user->id)->when($exceptId, fn ($q) => $q->where(fn ($w) => $w->whereNull('user_device_id')->orWhere('user_device_id', '!=', $exceptId)))->delete();

        return UserDevice::where('user_id', $user->id)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->delete();
    }

    /** Nama yang mudah dikenali dari User-Agent, mis. "Chrome di Android". */
    public static function nameFrom(?string $ua): string
    {
        $ua = (string) $ua;
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux', default => 'perangkat lain',
        };
        $app = match (true) {
            str_contains($ua, NativeShell::MARK) => 'Aplikasi', str_contains($ua, 'SamsungBrowser') => 'Samsung Internet', str_contains($ua, 'Edg') => 'Edge',
            str_contains($ua, 'Firefox') || str_contains($ua, 'FxiOS') => 'Firefox', str_contains($ua, 'Chrome') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari', default => 'Peramban',
        };

        return "{$app} di {$os}";
    }

    private static function sign(string $body): string
    {
        return substr(hash_hmac('sha256', 'perangkat|'.$body, (string) config('app.key')), 0, 32);
    }
}
