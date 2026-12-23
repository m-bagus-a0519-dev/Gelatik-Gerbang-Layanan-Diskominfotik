<?php

namespace App\Support;

/**
 * Batas unggah yang benar-benar berlaku: yang terkecil dari pengaturan portal (portal.max_upload_kb) dan batas PHP
 * (upload_max_filesize, post_max_size). Dipakai tampilan ("maks. N MB"), pemeriksaan di peramban, dan pesan galat,
 * agar teks tidak menjanjikan lebih dari yang diterima server.
 */
class Uploads
{
    public static function maxKb(): int
    {
        return (int) min(array_filter([
            (int) config('portal.max_upload_kb'),
            self::iniKb((string) ini_get('upload_max_filesize')),
            self::iniKb((string) ini_get('post_max_size')),
        ]) ?: [(int) config('portal.max_upload_kb')]);
    }

    public static function label(): string
    {
        $mb = self::maxKb() / 1024;

        return (floor($mb) == $mb ? (int) $mb : round($mb, 1)).' MB';
    }

    /** "8M" → 8192; "0" atau kosong = tanpa batas (null). */
    private static function iniKb(string $v): ?int
    {
        $v = trim($v);
        if ($v === '' || $v === '0' || $v === '-1') {
            return null;
        }
        $n = (float) $v;

        return (int) match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 * 1024, 'm' => $n * 1024, 'k' => $n, default => $n / 1024,
        };
    }
}
