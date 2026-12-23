<?php

namespace App\Modules;

use App\Models\FeatureSwitch;
use Illuminate\Contracts\Foundation\Application;

/**
 * Pendaftar modul (docs/08 §3.1): memindai modules/<nama>/module.json tanpa mengimpor kelas modul di kode inti.
 * Inti hanya membaca metadata JSON lalu mendaftarkan provider yang tercantum.
 */
final class ModuleRegistry
{
    /** @var list<array{key: string, name: string, description: string, switch: string, version: string, provider: string, dir: string}>|null */
    private static ?array $cache = null;

    /** @return list<array{key: string, name: string, description: string, switch: string, version: string, provider: string, dir: string}> */
    public static function discover(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        foreach (glob(base_path('modules/*/module.json')) ?: [] as $file) {
            $meta = json_decode((string) file_get_contents($file), true);
            if (! is_array($meta) || empty($meta['key']) || empty($meta['provider'])) {
                continue;
            }
            $key = (string) $meta['key'];
            $out[] = [
                'key' => $key,
                'name' => (string) ($meta['name'] ?? $key),
                'description' => (string) ($meta['description'] ?? ''),
                'switch' => (string) ($meta['switch'] ?? 'modul_'.$key),
                'version' => (string) ($meta['version'] ?? '1.0.0'),
                'provider' => (string) $meta['provider'],
                'dir' => dirname($file),
            ];
        }
        usort($out, fn ($a, $b) => strcmp($a['key'], $b['key']));

        return self::$cache = $out;
    }

    /** Daftarkan semua service provider modul yang ditemukan ke container Laravel. */
    public static function register(Application $app): void
    {
        Menu::reset();
        Slots::reset();
        foreach (self::discover() as $m) {
            if (class_exists($m['provider'])) {
                $app->register($m['provider']);
            }
        }
    }

    /** Daftar sakelar fitur (default nonaktif) untuk DatabaseSeeder::switches(). */
    public static function switches(): array
    {
        return array_map(fn ($m) => [
            $m['switch'],
            'Modul: '.$m['name'],
            $m['description'] ?: "Mengaktifkan modul {$m['name']} (v{$m['version']}).",
            'inactive',
            'Modul',
        ], self::discover());
    }

    /** Daftar modul yang sakelarnya sedang aktif. */
    public static function active(): array
    {
        return array_values(array_filter(self::discover(), fn ($m) => FeatureSwitch::enabled($m['switch'])));
    }

    public static function reset(): void
    {
        self::$cache = null;
    }
}
