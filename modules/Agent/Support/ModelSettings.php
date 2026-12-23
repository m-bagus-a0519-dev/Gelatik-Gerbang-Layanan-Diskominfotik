<?php

namespace Modules\Agent\Support;

use App\Models\SiteSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Penyedia model untuk asisten portal (docs/21 §8), diatur superadmin. Memakai bentuk API "chat completions" yang
 * didukung banyak penyedia, termasuk model yang dijalankan di server sendiri. Kosong = asisten memakai pencarian biasa.
 */
final class ModelSettings
{
    public static function configured(): bool
    {
        return SiteSetting::read('asisten_url') !== null && SiteSetting::read('asisten_model') !== null;
    }

    public static function forForm(): array
    {
        return ['url' => SiteSetting::read('asisten_url') ?? '', 'model' => SiteSetting::read('asisten_model') ?? '', 'has_key' => SiteSetting::read('asisten_kunci') !== null];
    }

    public static function save(array $d): void
    {
        $url = rtrim(trim((string) ($d['url'] ?? '')), '/') ?: null;
        $rows = ['asisten_url' => $url, 'asisten_model' => trim((string) ($d['model'] ?? '')) ?: null];
        if (! $url) {
            $rows = array_fill_keys(['asisten_url', 'asisten_model', 'asisten_kunci'], null);
        } elseif (filled($d['key'] ?? null)) {
            $rows['asisten_kunci'] = Crypt::encryptString($d['key']);
        } elseif ($url !== SiteSetting::read('asisten_url')) {
            $rows['asisten_kunci'] = null; // kunci penyedia lama tidak boleh terkirim ke alamat baru
        }
        SiteSetting::putMany($rows);
    }

    public static function url(): string
    {
        return SiteSetting::read('asisten_url').'/chat/completions';
    }

    public static function model(): string
    {
        return (string) SiteSetting::read('asisten_model');
    }

    public static function key(): ?string
    {
        try {
            $v = SiteSetting::read('asisten_kunci');

            return $v ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
