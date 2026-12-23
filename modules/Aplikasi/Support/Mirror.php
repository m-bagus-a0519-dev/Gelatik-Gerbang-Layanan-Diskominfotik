<?php

namespace Modules\Aplikasi\Support;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RememberedDevice;
use App\Http\Middleware\SecureSession;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjalankan rute web yang sama untuk aplikasi (docs/22 §4): controller, pemeriksaan hak, dan validasinya persis kode
 * web, hanya login dan bentuk jawabannya yang berbeda. Karena itu fitur web baru otomatis tersedia untuk kunci "penuh".
 */
final class Mirror
{
    /** Middleware milik peramban: cookie, CSRF, dan bungkus halaman. Yang memeriksa hak tetap dijalankan. */
    private const SKIP = [
        \Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        RememberedDevice::class, SecureSession::class, HandleInertiaRequests::class,
    ];

    public function __construct(private Router $router) {}

    /** @return list<Route> rute web yang butuh login, yaitu semua fitur portal */
    public function routes(): array
    {
        return collect($this->router->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => $this->mirrored($r))->values()->all();
    }

    public function handle(Request $outer, string $path, ApiKey $key, User $user): Response
    {
        $request = $this->inner($outer, $path);
        $route = $this->router->getRoutes()->match($request);
        abort_unless($this->mirrored($route), 404, 'Alamat ini tidak tersedia untuk aplikasi.');
        abort_unless(Packages::allows($key, $user, $route), 403, 'Fitur ini tidak termasuk paket aplikasi Anda.');
        $request->setRouteResolver(fn () => $route);
        Inertia::flushShared(); // data bungkus halaman web tidak ikut
        $app = app();
        $app->instance('request', $request);
        try {
            $response = (new Pipeline($app))->send($request)
                ->through(array_values(array_filter($this->router->gatherRouteMiddleware($route), fn ($m) => ! in_array(is_string($m) ? explode(':', $m)[0] : $m, self::SKIP, true))))
                ->then(fn (Request $r) => $this->router->prepareResponse($r, $route->run()));
        } finally {
            $app->instance('request', $outer);
        }

        return $this->shape($response, $request);
    }

    private function mirrored(Route $r): bool
    {
        return in_array('email.ok', $r->middleware(), true) || $r->uri() === 'akun/sandi';
    }

    private function inner(Request $outer, string $path): Request
    {
        $query = $outer->getQueryString();
        $request = $outer->duplicate(null, null, null, null, null, ['REQUEST_URI' => '/'.$path.($query ? "?{$query}" : '')] + $outer->server->all());
        // Halaman dijawab sebagai data (props), sama seperti yang diterima React di web.
        $request->headers->set('X-Inertia', 'true');
        $request->setLaravelSession($outer->session());
        $request->setUserResolver($outer->getUserResolver());

        return $request;
    }

    /** Bentuk jawaban: halaman menjadi {halaman, data}; tindakan menjadi {pesan, tujuan}; galat isian menjadi 422. */
    private function shape(Response $response, Request $request): Response
    {
        if ($response instanceof JsonResponse && $response->headers->has('X-Inertia')) {
            $page = $response->getData(true);

            return response()->json(['halaman' => $page['component'], 'data' => array_diff_key($page['props'], ['errors' => 1])], $response->getStatusCode());
        }
        if (! $response instanceof RedirectResponse) {
            return $response;
        }
        $session = $request->session();
        $errors = $session->get('errors')?->getBag('default')->toArray() ?? [];
        if (isset($errors['butuh_sandi'])) {
            return response()->json(['message' => $errors['butuh_sandi'][0], 'kode' => 'butuh_sandi'], 423);
        }
        if ($errors) {
            return response()->json(['message' => collect($errors)->flatten()->first(), 'errors' => $errors], 422);
        }
        if ($error = $session->get('error')) {
            return response()->json(['message' => $error], 422);
        }
        $to = parse_url($response->getTargetUrl());

        return response()->json(array_filter([
            'message' => $session->get('success') ?? 'Berhasil.',
            'tujuan' => ($to['path'] ?? '/').(isset($to['query']) ? "?{$to['query']}" : ''),
            // Hanya untuk pengelola: sandi akun baru atau kunci baru, tampil sekali seperti di web.
            'sandi_baru' => $session->get('credential'), 'kunci_baru' => $session->get('api_key'),
        ]));
    }
}
