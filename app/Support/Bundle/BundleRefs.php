<?php

namespace App\Support\Bundle;

/** Mengganti ID rujukan yang tersimpan di dalam JSON (definisi alur, isian formulir, kebutuhan, dan bagian tugas tim). */
final class BundleRefs
{
    /**
     * @param  array<string, callable>  $by  [nama kunci => fn (int $id): ?int]; kunci "items" diterapkan pada tiap angka di daftarnya
     */
    public static function map(array $data, array $by): array
    {
        foreach ($data as $k => $v) {
            if (is_string($k) && isset($by[$k])) {
                if ($k === 'items' && is_array($v) && $v && array_filter($v, 'is_int') === $v) {
                    $data[$k] = array_values(array_filter(array_map($by[$k], $v)));

                    continue;
                }
                if ($k !== 'items' && is_numeric($v)) {
                    $data[$k] = $by[$k]((int) $v);

                    continue;
                }
            }
            if (is_array($v)) {
                $data[$k] = self::map($v, $by);
            }
        }

        return $data;
    }
}
