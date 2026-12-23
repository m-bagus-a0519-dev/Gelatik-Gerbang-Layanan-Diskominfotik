<?php

namespace Modules\Aplikasi;

use App\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Aplikasi\Http\Middleware\EnsureAppKey;
use Modules\Aplikasi\Http\Middleware\EnsureAppUser;

/** Modul API Aplikasi (docs/22): login per perangkat dan semua fitur web lewat /api/aplikasi/v1. */
class AplikasiServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'aplikasi';
    }

    protected function bootModule(): void
    {
        $this->app['router']->aliasMiddleware('aplikasi.kunci', EnsureAppKey::class);
        $this->app['router']->aliasMiddleware('aplikasi.masuk', EnsureAppUser::class);
        Route::prefix('api/aplikasi/v1')->middleware(['feature:'.$this->switchKey(), 'aplikasi.kunci'])->group($this->modulePath('routes/api.php'));
    }
}
