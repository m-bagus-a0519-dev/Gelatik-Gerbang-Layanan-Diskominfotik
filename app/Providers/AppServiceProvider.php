<?php

namespace App\Providers;

use App\Modules\ModuleRegistry;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;

/** Pendaftaran layanan aplikasi dan pemindaian modul (docs/08). Event/listener alur ditemukan otomatis dari app/Listeners. */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        ModuleRegistry::register($this->app);
    }

    public function boot(): void
    {
        $this->trustProxies();
    }

    /**
     * Header proxy (Cloudflare Tunnel / reverse proxy) agar skema HTTPS dan host terbaca benar. Dibaca dari config
     * (bukan env() di bootstrap/app.php) supaya nilai .env dan config:cache berlaku.
     */
    private function trustProxies(): void
    {
        $proxies = trim((string) config('portal.trusted_proxies'));
        TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
    }
}
