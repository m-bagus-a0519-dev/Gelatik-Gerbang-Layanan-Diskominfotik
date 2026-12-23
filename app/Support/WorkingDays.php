<?php

namespace App\Support;

use App\Models\SiteSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Hitungan hari kerja (Senin–Jumat, waktu Jakarta) tanpa hari libur yang dicatat superadmin. Satu hari kerja = 24 jam.
 * Dipakai batas tertahan, rata-rata lama pengerjaan, dan perkiraan giliran (docs/14 §8).
 */
final class WorkingDays
{
    private const ZONE = 'Asia/Jakarta';

    /** @return list<string> tanggal libur, YYYY-MM-DD */
    public static function holidays(): array
    {
        return array_values(array_filter(explode(',', SiteSetting::read('hari_libur', ''))));
    }

    /** Lama antara dua waktu dalam detik, hanya yang jatuh di hari kerja. */
    public static function seconds(CarbonInterface $from, CarbonInterface $to): int
    {
        if ($to->lte($from)) {
            return 0;
        }
        $off = array_flip(self::holidays());
        $cursor = Carbon::parse($from)->timezone(self::ZONE);
        $end = Carbon::parse($to)->timezone(self::ZONE);
        $total = 0;
        while ($cursor->lt($end)) {
            $next = $cursor->copy()->startOfDay()->addDay()->min($end);
            if (self::isWorkday($cursor, $off)) {
                $total += (int) $cursor->diffInSeconds($next, true);
            }
            $cursor = $next;
        }

        return $total;
    }

    public static function between(CarbonInterface $from, CarbonInterface $to): float
    {
        return self::seconds($from, $to) / 86400;
    }

    /** Waktu yang tepat $days hari kerja sebelum sekarang. Yang terakhir bergerak sebelum ini berarti lewat batas. */
    public static function ago(int $days): Carbon
    {
        $off = array_flip(self::holidays());
        $left = $days * 86400;
        $cursor = now()->timezone(self::ZONE);
        for ($guard = 0; $left > 0 && $guard < 2000; $guard++) {
            $start = $cursor->copy()->startOfDay();
            // Tepat tengah malam: hari yang dihitung adalah hari sebelumnya.
            $start = $start->eq($cursor) ? $start->subDay() : $start;
            if (self::isWorkday($start, $off)) {
                $span = (int) $start->diffInSeconds($cursor, true);
                if ($span >= $left) {
                    return $cursor->subSeconds($left)->utc();
                }
                $left -= $span;
            }
            $cursor = $start;
        }

        return $cursor->utc();
    }

    /** Lama pengerjaan satu langkah dalam hari kerja, tanpa waktu menunggu OPD. Tanpa catatan waktu dihitung setengah hari. */
    public static function stage(object $stage): float
    {
        if (! $stage->started_at || ! $stage->completed_at) {
            return 0.5;
        }

        return max(0, self::seconds(Carbon::parse($stage->started_at), Carbon::parse($stage->completed_at)) - (int) $stage->opd_wait_seconds) / 86400;
    }

    /** @param array<string, int> $off */
    private static function isWorkday(CarbonInterface $day, array $off): bool
    {
        return ! $day->isWeekend() && ! isset($off[$day->toDateString()]);
    }
}
