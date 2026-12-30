<?php

namespace App\Workflow;

use Illuminate\Http\UploadedFile;

/**
 * Aturan nilai jawaban kartu untuk setiap jenis komponen (kecuali unggahan berkas). Dipakai bersama oleh
 * pengajuan OPD (SubmitServiceRequest) dan respons kartu di tengah proses (CardService) agar aturannya tidak bercabang.
 */
final class CardValueRules
{
    public const MAX_URL = 2000;

    /** Ubah nilai mentah dari formulir ke bentuk yang disimpan. Tidak memeriksa apa pun. */
    public static function normalize(array $c, mixed $raw): mixed
    {
        return match ($c['type']) {
            'multi' => array_values(array_unique(array_filter((array) $raw, fn ($v) => is_string($v) && $v !== ''))),
            'number' => $raw === null || $raw === '' ? null : (is_numeric($raw) ? 0 + $raw : $raw),
            'toggle' => match ($raw) {
                true, 1, '1', 'true', 'on' => true,
                false, 0, '0', 'false', 'off' => false,
                default => null,
            },
            'time' => self::jam($raw),
            'choice', 'date', 'url', 'email', 'note', 'text' => is_string($raw) && trim($raw) !== '' ? trim($raw) : null,
            'table' => self::rows($c, $raw),
            default => $raw,
        };
    }

    /**
     * Isian bersyarat (F-7): "show_if": {"key": kunci isian lain di kartu yang sama, "value": nilai pemicu}. Isian yang
     * tersembunyi tidak wajib dan nilainya tidak disimpan. $values = nilai mentah semua isian kartu.
     */
    public static function visible(array $c, array $components, array $values): bool
    {
        $cond = $c['show_if'] ?? null;
        if (! $cond || empty($cond['key'])) {
            return true;
        }
        $src = collect($components)->firstWhere('key', $cond['key']);
        if (! $src || ! self::visible($src, array_filter($components, fn ($x) => ($x['key'] ?? null) !== $c['key']), $values)) {
            return false;
        }
        $v = self::normalize($src, $values[$cond['key']] ?? null);
        $want = $src['type'] === 'toggle' ? self::normalize($src, $cond['value'] ?? null) : ($cond['value'] ?? null);

        return is_array($v) ? in_array($want, $v, true) : $v === $want;
    }

    /** Kosong: tidak ada jawaban. Angka 0 dan "tidak" tetap jawaban. */
    public static function kosong(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    /** Pesan galat untuk satu jawaban yang sudah dinormalisasi, atau null bila sah. */
    public static function error(array $c, mixed $v): ?string
    {
        $label = $c['label'] ?? $c['key'];
        if (self::kosong($v)) {
            if (empty($c['required'])) {
                return null;
            }

            return match ($c['type']) {
                'multi' => "{$label} wajib dipilih minimal satu.",
                'table' => "{$label} wajib diisi minimal satu baris.",
                default => "{$label} wajib diisi.",
            };
        }

        return match ($c['type']) {
            'choice' => is_string($v) && in_array($v, $c['options'] ?? [], true) ? null : "Pilihan untuk {$label} tidak dikenal.",
            'multi' => is_array($v) && array_diff($v, $c['options'] ?? []) === [] ? null : "Pilihan untuk {$label} tidak dikenal.",
            'date' => self::tanggalSah($v) ? null : "{$label} harus berupa tanggal yang valid.",
            'time' => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? null : "{$label} harus berupa jam, misalnya 09:00.",
            'email' => is_string($v) && filter_var($v, FILTER_VALIDATE_EMAIL) !== false ? null : "{$label} harus berupa alamat email, misalnya nama@contoh.go.id.",
            'number' => self::angka($c, $v),
            'url' => self::urlSah($v) ? null : "{$label} harus berupa tautan yang diawali http:// atau https://.",
            'table' => self::tabel($c, $v),
            default => null,
        };
    }

    /** Batas jenis dan ukuran berkas per isian unggah (F-8), atau null bila sah. Batas umum portal diperiksa terpisah. */
    public static function fileError(array $c, UploadedFile $file): ?string
    {
        $label = $c['label'] ?? $c['key'];
        $ext = ComponentRules::extensions($c);
        if ($ext && ! in_array(strtolower($file->getClientOriginalExtension()), $ext, true)) {
            return "{$label} harus berupa berkas ".implode(', ', $c['accept']).'.';
        }
        if (! empty($c['max_kb']) && $file->getSize() > $c['max_kb'] * 1024) {
            return "{$label} maksimal ".self::ukuran((int) $c['max_kb']).'.';
        }

        return null;
    }

    public static function ukuran(int $kb): string
    {
        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1, ',', ''), '0'), ',').' MB' : "{$kb} KB";
    }

    /** Baris tabel isian: hanya kolom yang dikenal, sel kosong dibuang, baris kosong seluruhnya dibuang. */
    private static function rows(array $c, mixed $raw): array
    {
        $keys = array_column($c['columns'] ?? [], 'key');
        $out = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $row) {
            $clean = [];
            foreach ($keys as $k) {
                $v = is_array($row) ? ($row[$k] ?? null) : null;
                if (is_scalar($v) && trim((string) $v) !== '') {
                    $clean[$k] = trim((string) $v);
                }
            }
            if ($clean) {
                $out[] = $clean;
            }
        }

        return $out;
    }

    private static function tabel(array $c, mixed $v): ?string
    {
        $label = $c['label'] ?? $c['key'];
        $max = (int) ($c['max_rows'] ?? 50);
        if (! is_array($v) || count($v) > $max) {
            return "{$label} maksimal {$max} baris.";
        }
        foreach ($v as $i => $row) {
            foreach ($c['columns'] ?? [] as $col) {
                $x = $row[$col['key']] ?? null;
                if ($x === null) {
                    continue;
                }
                $bad = match ($col['type']) {
                    'number' => ! is_numeric($x),
                    'date' => ! self::tanggalSah($x),
                    default => mb_strlen($x) > 500,
                };
                if ($bad) {
                    return "{$label} baris ".($i + 1).": {$col['label']} tidak sesuai.";
                }
            }
        }

        return null;
    }

    private static function tanggalSah(mixed $v): bool
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** Jam disimpan sebagai JJ:MM. "9.30" dan "09:30:00" (bot, peramban) disamakan; selain itu dibiarkan agar ditolak error(). */
    private static function jam(mixed $raw): ?string
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', trim($raw), $m) ? str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2] : trim($raw);
    }

    private static function angka(array $c, mixed $v): ?string
    {
        $label = $c['label'] ?? $c['key'];
        if (! is_numeric($v)) {
            return "{$label} harus berupa angka.";
        }
        if (isset($c['min']) && $v < $c['min']) {
            return "{$label} minimal {$c['min']}.";
        }
        if (isset($c['max']) && $v > $c['max']) {
            return "{$label} maksimal {$c['max']}.";
        }

        return null;
    }

    private static function urlSah(mixed $v): bool
    {
        if (! is_string($v) || mb_strlen($v) > self::MAX_URL) {
            return false;
        }
        $scheme = strtolower((string) parse_url($v, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($v, FILTER_VALIDATE_URL) !== false;
    }
}
