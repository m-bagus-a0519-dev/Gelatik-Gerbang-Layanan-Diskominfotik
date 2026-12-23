<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Sakelar fitur. Pakai FeatureSwitch::enabled('kunci') atau activeKeys() agar membaca dari cache,
 * tanpa menembak kueri basis data di setiap permintaan halaman.
 */
class FeatureSwitch extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    public static function map(): array
    {
        return Cache::rememberForever('feature_switches', fn () => static::pluck('status', 'key')->all());
    }

    public static function enabled(string $key): bool
    {
        return (static::map()[$key] ?? null) === 'active';
    }

    /** @return list<string> daftar kunci sakelar berstatus aktif (dari cache). */
    public static function activeKeys(): array
    {
        return array_values(array_keys(array_filter(static::map(), fn ($s) => $s === 'active')));
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('feature_switches'));
        static::deleted(fn () => Cache::forget('feature_switches'));
    }
}
