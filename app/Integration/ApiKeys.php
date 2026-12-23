<?php

namespace App\Integration;

use App\Models\ApiCall;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Membuat, memeriksa, dan mencatat pemakaian kunci akses. Dipakai modul API Layanan, Agen, dan API Aplikasi. */
final class ApiKeys
{
    private const PREFIX = ['layanan' => 'spbe_live_', 'agen' => 'spbe_agen_', 'aplikasi' => 'spbe_app_'];

    /** @return array{0: ApiKey, 1: string} kunci tersimpan dan teks aslinya (hanya tersedia di sini) */
    public static function issue(string $module, array $attributes): array
    {
        $plain = self::PREFIX[$module].Str::random(40);

        return [ApiKey::create(['module' => $module, 'prefix' => substr($plain, 0, 14), 'key_hash' => hash('sha256', $plain)] + $attributes), $plain];
    }

    /**
     * Periksa kunci dari header "Authorization: Bearer …" (atau $plain bila dari header lain). $limit = false untuk
     * aplikasi, karena satu kunci dipakai banyak orang; batasnya dihitung per perangkat. Kembalikan kunci, atau [status HTTP, pesan] bila ditolak.
     *
     * @return ApiKey|array{0: int, 1: string}
     */
    public static function check(Request $request, string $module, ?string $plain = null, bool $limit = true): ApiKey|array
    {
        $plain ??= (string) $request->bearerToken();
        $key = $plain === '' ? null : ApiKey::where('module', $module)->where('key_hash', hash('sha256', $plain))->first();
        if (! $key) {
            // Menebak kunci dibatasi per alamat; kunci yang sah punya batasnya sendiri.
            if (! RateLimiter::attempt('kunci-salah:'.$request->ip(), 30, fn () => true, 60)) {
                return [429, 'Terlalu banyak percobaan. Coba lagi sebentar.'];
            }

            return [401, $plain === '' ? ($module === 'aplikasi' ? 'Sertakan kunci di header X-Kunci-Aplikasi.' : 'Sertakan kunci di header Authorization: Bearer.') : 'Kunci tidak dikenal.'];
        }
        if ($reason = $key->blockedReason()) {
            return [401, $reason];
        }
        if ($limit && ! RateLimiter::attempt("kunci:{$key->id}", $key->rate_per_minute, fn () => true, 60)) {
            return [429, "Batas {$key->rate_per_minute} panggilan per menit terlewati."];
        }

        return $key;
    }

    public static function record(string $module, string $action, ?ApiKey $key = null, ?User $user = null, ?int $requestId = null, ?int $level = null, int $status = 200): void
    {
        ApiCall::create(['module' => $module, 'action' => Str::limit($action, 97, '…'), 'api_key_id' => $key?->id, 'user_id' => $user?->id,
            'service_request_id' => $requestId, 'level' => $level, 'status' => $status]);
        if ($key && (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute()))) {
            $key->newQuery()->whereKey($key->id)->update(['last_used_at' => now()]);
        }
    }
}
