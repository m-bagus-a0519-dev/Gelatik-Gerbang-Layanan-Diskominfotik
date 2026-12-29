<?php

namespace App\Workflow;

use App\Models\Service;

/**
 * Judul permohonan dari jawaban OPD (docs/28 B5): admin website menandai satu pertanyaan di formulir pengajuan ("as_title"),
 * sehingga OPD tidak menulis hal yang sama dua kali. Tanda hanya berlaku bila jawabannya pasti ada dan boleh dibaca semua tim;
 * selain itu OPD tetap mengisi kolom judul seperti biasa.
 */
final class TitleQuestion
{
    public const MAX = 200;

    public static function usable(array $c): bool
    {
        return ! empty($c['as_title']) && ($c['type'] ?? '') === 'text' && ! empty($c['required']) && empty($c['secret']) && empty($c['show_if']['key']);
    }

    /** @return array{card: string, key: string}|null letak pertanyaannya, memakai id kartu di formulir pengajuan */
    public static function of(Definition $def): ?array
    {
        foreach ($def->phases()[0]['service_cards'] ?? [] as $card) {
            foreach ($card['components'] ?? [] as $c) {
                if (self::usable($c)) {
                    return ['card' => ServiceCards::FORM_PREFIX.$card['key'], 'key' => $c['key']];
                }
            }
        }

        return null;
    }

    public static function for(?Service $s): ?array
    {
        return $s?->activeVersion ? self::of(Definition::of($s->activeVersion)) : null;
    }

    /** Judul yang ditulis pemohon, atau jawaban pertanyaan judul bila tidak ditulis. $cards = jawaban per kartu. */
    public static function resolve(?Service $s, mixed $title, mixed $cards): mixed
    {
        if (filled($title) || ! ($at = self::for($s))) {
            return $title;
        }
        $answer = is_array($cards) ? ($cards[$at['card']][$at['key']] ?? null) : null;

        return is_string($answer) && trim($answer) !== '' ? mb_substr(trim($answer), 0, self::MAX) : null;
    }
}
