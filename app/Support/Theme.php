<?php

namespace App\Support;

use App\Models\FeatureSwitch;
use App\Models\SiteSetting;

/**
 * Tema portal (docs/08 §3.5): dari satu warna utama, satu warna aksen, dan bentuk sudut menjadi variabel CSS. Bawaan ada
 * di resources/css/app.css; kelas ini hanya mengeluarkan CSS bila modul Tema menyala dan ada yang diubah.
 */
final class Theme
{
    public const DEFAULTS = ['utama' => '#13213F', 'aksen' => '#F2B33D', 'sudut' => 'standar'];

    public const CORNERS = ['tegas' => 0.4, 'standar' => 1.0, 'membulat' => 1.4];

    private const RADII = ['md' => 0.375, 'lg' => 0.5, 'xl' => 0.75, '2xl' => 1.0, '3xl' => 1.5];

    /** @return array{utama: string, aksen: string, sudut: string} */
    public static function current(): array
    {
        if (! FeatureSwitch::enabled('modul_tema')) {
            return self::DEFAULTS;
        }

        return array_combine(array_keys(self::DEFAULTS), array_map(fn ($k) => SiteSetting::read("tema_{$k}", self::DEFAULTS[$k]), array_keys(self::DEFAULTS)));
    }

    public static function save(array $t): void
    {
        SiteSetting::putMany(collect(self::DEFAULTS)->mapWithKeys(fn ($v, $k) => ["tema_{$k}" => strtoupper($t[$k]) === strtoupper($v) ? null : $t[$k]])->all());
    }

    public static function css(): string
    {
        $vars = self::variables(self::current());

        return $vars ? ':root{'.implode('', array_map(fn ($k, $v) => "{$k}:{$v};", array_keys($vars), $vars)).'}' : '';
    }

    /** @return array<string, string> hanya bagian yang berbeda dari bawaan */
    public static function variables(array $t): array
    {
        $out = [];
        if (strtoupper($t['utama']) !== self::DEFAULTS['utama']) {
            [$h, $s, $l] = self::hsl($t['utama']);
            $mid = min(0.62, max($s, min($s * 1.4, 0.45))); // warna abu-abu tetap abu-abu
            foreach ([50 => 0.95, 100 => 0.9, 200 => 0.8, 300 => 0.69, 400 => 0.56, 500 => 0.43] as $step => $light) {
                $out["--color-brand-{$step}"] = self::hex($h, $mid, $light);
            }
            foreach ([600 => 0.6, 700 => 0.35, 800 => 0.15] as $step => $mix) {
                $out["--color-brand-{$step}"] = self::hex($h, $s + ($mid - $s) * $mix, $l + (0.43 - $l) * $mix);
            }
            $out['--color-brand-900'] = $t['utama'];
            $out['--color-brand-950'] = self::hex($h, $s, $l * 0.68);
        }
        if (strtoupper($t['aksen']) !== self::DEFAULTS['aksen']) {
            [$h, $s, $l] = self::hsl($t['aksen']);
            $out += ['--color-gold-50' => self::hex($h, $s, 0.96), '--color-gold-100' => self::hex($h, $s, 0.92), '--color-gold-200' => self::hex($h, $s, max($l, 0.8)),
                '--color-gold-300' => self::hex($h, $s, min(0.9, $l + 0.1)), '--color-gold-400' => $t['aksen'],
                '--color-gold-500' => self::hex($h, $s, $l * 0.82), '--color-gold-600' => self::hex($h, $s, $l * 0.64)];
        }
        $scale = self::CORNERS[$t['sudut']] ?? 1.0;
        if ($scale !== 1.0) {
            foreach (self::RADII as $k => $rem) {
                $out["--radius-{$k}"] = round($rem * $scale, 3).'rem';
            }
        }

        return $out;
    }

    /** Peringatan keterbacaan; tidak mengunci pilihan pengelola. @return list<string> */
    public static function warnings(array $t): array
    {
        return array_values(array_filter([
            self::contrast($t['utama'], '#FFFFFF') < 4.5 ? 'Warna utama terlalu terang: tulisan putih di atasnya sulit dibaca.' : null,
            self::contrast($t['aksen'], $t['utama']) < 4.5 ? 'Warna aksen kurang kontras dengan warna utama: tulisan pada tombol dan menu sulit dibaca.' : null,
        ]));
    }

    public static function contrast(string $a, string $b): float
    {
        $l = array_map(function (string $hex) {
            [$r, $g, $b] = array_map(fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, self::rgb($hex));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        }, [$a, $b]);

        return (max($l) + 0.05) / (min($l) + 0.05);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($c) => $c / 255, self::rgb($hex));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;
        if ($d == 0) {
            return [0.0, 0.0, $l];
        }
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6), $g => ($b - $r) / $d + 2, default => ($r - $g) / $d + 4,
        };

        return [$h / 6, $d / (1 - abs(2 * $l - 1)), $l];
    }

    private static function hex(float $h, float $s, float $l): string
    {
        $f = function (int $n) use ($h, $s, $l) {
            $k = fmod($n + $h * 12, 12);

            return (int) round(255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return sprintf('#%02X%02X%02X', $f(0), $f(8), $f(4));
    }
}
