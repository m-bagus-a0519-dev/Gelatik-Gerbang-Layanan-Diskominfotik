<?php

namespace App\Modules;

use App\Models\FeatureSwitch;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Kelas dasar semua service provider modul (docs/08 §3.1).
 * Migrasi selalu didaftarkan agar skema database konsisten; rute, menu, slot, dan listener
 * otomatis dikunci di balik sakelar modul_<key> sehingga saat sakelar nonaktif modul tidak aktif sama sekali.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract public function key(): string;

    /** Dijalankan saat boot untuk mendaftarkan rute, menu, slot, dan listener modul lewat helper terpagar sakelar. */
    abstract protected function bootModule(): void;

    public function switchKey(): string
    {
        return 'modul_'.$this->key();
    }

    public function isEnabled(): bool
    {
        return FeatureSwitch::enabled($this->switchKey());
    }

    public function boot(): void
    {
        $mig = $this->modulePath('database/migrations');
        if (is_dir($mig)) {
            $this->migrations($mig);
        }
        $this->bootModule();
    }

    /** Path absolut ke berkas/folder di dalam direktori modul ini. */
    protected function modulePath(string $relative = ''): string
    {
        $file = (new ReflectionClass(static::class))->getFileName();
        $dir = dirname((string) $file);
        if (basename($dir) === 'src') {
            $dir = dirname($dir);
        }

        return $relative === '' ? $dir : $dir.DIRECTORY_SEPARATOR.ltrim($relative, '/\\');
    }

    /** Muat rute web modul dengan pagar middleware feature:modul_<key> (404 saat nonaktif). */
    protected function routes(string $relativePath = 'routes/web.php'): void
    {
        $full = $this->modulePath($relativePath);
        if (is_file($full)) {
            Route::middleware(['web', 'feature:'.$this->switchKey()])->group($full);
        }
    }

    /** Muat rute API modul (/api/v1) dengan pagar middleware feature:modul_<key>. */
    protected function apiRoutes(string $relativePath = 'routes/api.php'): void
    {
        $full = $this->modulePath($relativePath);
        if (is_file($full)) {
            Route::prefix('api/v1')->middleware(['api', 'feature:'.$this->switchKey()])->group($full);
        }
    }

    protected function migrations(string $path): void
    {
        $this->loadMigrationsFrom($path);
    }

    protected function menu(array $item): void
    {
        Menu::add($item, $this->switchKey());
    }

    protected function slot(string $slot, string $component, ?callable $props = null): void
    {
        Slots::add($slot, $component, $props, $this->switchKey());
    }

    /** Dengarkan event alur hanya bila sakelar modul aktif (baca-saja; ubah status tetap lewat WorkflowEngine). */
    protected function listen(string $event, callable $handler): void
    {
        $switch = $this->switchKey();
        Event::listen($event, function ($payload) use ($switch, $handler) {
            if (FeatureSwitch::enabled($switch)) {
                $handler($payload);
            }
        });
    }
}
