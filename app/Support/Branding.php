<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Identitas portal (nama, subjudul, nama instansi, logo). Nilai dari site_settings, jatuh ke config('portal.branding').
 * Hasil Branding::data() disimpan di cache hingga diubah superadmin; logo disimpan di disk privat.
 */
class Branding
{
    public const KEYS = ['name', 'subtitle', 'institution', 'contact'];

    private const LOGO_KEY = 'brand_logo';

    private const CACHE_KEY = 'portal_branding_v2';

    public static function get(string $key): string
    {
        return SiteSetting::read("brand_{$key}", config("portal.branding.{$key}")) ?? '';
    }

    public static function logoPath(): ?string
    {
        $path = SiteSetting::read(self::LOGO_KEY);

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    /** URL logo dengan penanda versi supaya peramban mengambil ulang setelah diganti; null = pakai logo bawaan. */
    public static function logoUrl(): ?string
    {
        $path = self::logoPath();

        return $path ? '/branding/logo?v='.substr(md5($path), 0, 8) : null;
    }

    /** @return array{name: string, subtitle: string, institution: string, contact: string, logo: string|null} */
    public static function data(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => [
            'name' => self::get('name'),
            'subtitle' => self::get('subtitle'),
            'institution' => self::get('institution'),
            'contact' => self::get('contact'),
            'logo' => self::logoUrl(),
        ]);
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Simpan teks identitas. String kosong = kembali ke bawaan. */
    public static function saveTexts(array $values): void
    {
        $rows = [];
        foreach (self::KEYS as $k) {
            if (array_key_exists($k, $values)) {
                $v = trim((string) $values[$k]);
                $rows["brand_{$k}"] = $v === '' || $v === config("portal.branding.{$k}") ? null : $v;
            }
        }
        SiteSetting::putMany($rows);
        self::clearCache();
    }

    public static function saveLogo(UploadedFile $file): void
    {
        $old = SiteSetting::read(self::LOGO_KEY);
        $path = $file->storeAs('branding', 'logo-'.bin2hex(random_bytes(6)).'.'.strtolower($file->extension()), 'local');
        SiteSetting::putMany([self::LOGO_KEY => $path]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        self::generatePwaIcons($path);
        self::clearCache();
    }

    public static function removeLogo(): void
    {
        if ($old = SiteSetting::read(self::LOGO_KEY)) {
            Storage::disk('local')->delete($old);
        }
        foreach ([180, 192, 512] as $size) {
            Storage::disk('local')->delete("branding/pwa-icon-{$size}.png");
        }
        Storage::disk('local')->delete('branding/pwa-icon-maskable-512.png');
        SiteSetting::putMany([self::LOGO_KEY => null]);
        self::clearCache();
    }

    /** Path ikon PWA yang dibuat dari logo Identitas portal (180/192/512/maskable-512), null bila belum ada. */
    public static function pwaIconPath(string $variant): ?string
    {
        if (! in_array($variant, ['180', '192', '512', 'maskable-512'], true)) {
            return null;
        }
        $p = "branding/pwa-icon-{$variant}.png";

        return Storage::disk('local')->exists($p) ? $p : null;
    }

    /** Buat ulang ikon PNG 180/192/512/maskable-512 dari logo yang diunggah (jika ekstensi GD tersedia). */
    private static function generatePwaIcons(string $logoPath): void
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
            return;
        }
        $raw = Storage::disk('local')->get($logoPath);
        if (! $raw) {
            return;
        }
        $src = @imagecreatefromstring($raw);
        if (! $src) {
            return;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        foreach ([['180', 180, false], ['192', 192, false], ['512', 512, false], ['maskable-512', 512, true]] as [$name, $size, $maskable]) {
            $dst = imagecreatetruecolor($size, $size);
            if ($maskable) {
                $bg = imagecolorallocate($dst, 19, 33, 63); // navy #13213F
                imagefill($dst, 0, 0, $bg);
                $pad = (int) round($size * 0.16);
            } else {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefill($dst, 0, 0, $trans);
                imagealphablending($dst, true);
                $pad = (int) round($size * 0.08);
            }
            $box = $size - 2 * $pad;
            $scale = min($box / max(1, $sw), $box / max(1, $sh));
            $dw = max(1, (int) round($sw * $scale));
            $dh = max(1, (int) round($sh * $scale));
            $dx = (int) floor(($size - $dw) / 2);
            $dy = (int) floor(($size - $dh) / 2);
            imagecopyresampled($dst, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
            ob_start();
            imagepng($dst);
            $png = ob_get_clean();
            imagedestroy($dst);
            if ($png) {
                Storage::disk('local')->put("branding/pwa-icon-{$name}.png", $png);
            }
        }
        imagedestroy($src);
    }
}
