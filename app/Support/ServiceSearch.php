<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Pencarian layanan kata per kata: setiap kata harus ditemukan, urutannya bebas, termasuk di kata kunci dari admin website.
 * Aturannya sama dengan pencarian di katalog (resources/js/lib/service-search.ts).
 */
final class ServiceSearch
{
    private const COLUMNS = ['name', 'code', 'category', 'description', 'keywords'];

    /** Huruf awal yang luluh setelah awalan me-: tanda → menandatangani, sewa → menyewa, kirim → mengirim, pakai → memakai. */
    private const MELTED = ['t' => 'n', 's' => 'ny', 'k' => 'ng', 'p' => 'm'];

    public static function apply(Builder $q, string $words): Builder
    {
        foreach (preg_split('/[\s,]+/', mb_strtolower($words), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $w = str_replace(['%', '_'], '', $w);
            $forms = [$w, ...(mb_strlen($w) > 3 && isset(self::MELTED[$w[0]]) ? ['me'.self::MELTED[$w[0]].substr($w, 1)] : [])];
            $q->where(function ($x) use ($forms) {
                foreach (self::COLUMNS as $col) {
                    foreach ($forms as $form) {
                        $x->orWhereLike($col, "%{$form}%");
                    }
                }
            });
        }

        return $q;
    }
}
