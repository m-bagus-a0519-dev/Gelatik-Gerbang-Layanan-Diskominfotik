<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Pengaturan situs kunci–nilai. Dibaca lewat cache; cache dikosongkan setiap kali ada perubahan. */
class SiteSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    private const CACHE = 'site_settings';

    /** @return array<string, string|null> */
    public static function cached(): array
    {
        return Cache::rememberForever(self::CACHE, fn () => static::query()->pluck('value', 'key')->all());
    }

    public static function read(string $key, ?string $default = null): ?string
    {
        $v = static::cached()[$key] ?? null;

        return $v === null || $v === '' ? $default : $v;
    }

    /** Simpan beberapa nilai sekaligus. Nilai null menghapus kunci (kembali ke bawaan). */
    public static function putMany(array $values): void
    {
        foreach ($values as $key => $value) {
            $value === null
                ? static::query()->whereKey($key)->delete()
                : static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget(self::CACHE);
        Cache::forget('portal_branding_v2');
    }
}
