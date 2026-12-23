<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

/** Header X-Forwarded-* hanya dipercaya dari proxy yang didaftarkan di config portal.trusted_proxies. */
class TrustedProxyTest extends TestCase
{
    public function test_header_dari_proxy_tak_dikenal_ditolak(): void
    {
        $this->assertSame(url('/login'), $this->redirectFor('10.9.9.9'));
        $this->assertStringStartsWith('http://', url('/login'));
    }

    public function test_header_dari_proxy_terdaftar_dipakai(): void
    {
        $this->assertSame('https://portal.example/login', $this->redirectFor('10.9.9.9, 127.0.0.1'));
    }

    private function redirectFor(string $proxies): string
    {
        config(['portal.trusted_proxies' => $proxies]);
        (new AppServiceProvider($this->app))->boot();

        return $this->get('/beranda', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'portal.example'])
            ->headers->get('Location');
    }
}
