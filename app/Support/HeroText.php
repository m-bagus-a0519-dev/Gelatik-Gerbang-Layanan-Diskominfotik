<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * Teks hero halaman depan (label, dua baris judul, deskripsi), diatur admin di menu Layanan unggulan.
 * Nilai dari site_settings, jatuh ke config('portal.hero').
 */
final class HeroText
{
    public const KEYS = ['badge', 'title', 'highlight', 'description'];

    /** @return array{badge: string, title: string, highlight: string, description: string} */
    public static function data(): array
    {
        $data = [];
        foreach (self::KEYS as $k) {
            $data[$k] = SiteSetting::read("hero_{$k}", config("portal.hero.{$k}")) ?? '';
        }

        return $data;
    }

    /** Simpan teks hero. Kosong atau sama dengan bawaan = kembali ke bawaan. */
    public static function save(array $values): void
    {
        $rows = [];
        foreach (self::KEYS as $k) {
            if (array_key_exists($k, $values)) {
                $v = trim((string) $values[$k]);
                $rows["hero_{$k}"] = $v === '' || $v === config("portal.hero.{$k}") ? null : $v;
            }
        }
        SiteSetting::putMany($rows);
    }
}
