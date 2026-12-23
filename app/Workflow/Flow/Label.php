<?php

namespace App\Workflow\Flow;

/** Penyamaan nama kebutuhan dan hasil kerja ("apa", bukan "dari siapa"): huruf kecil, spasi dirapikan. */
final class Label
{
    public static function norm(?string $label): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $label)));
    }
}
