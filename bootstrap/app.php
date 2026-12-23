<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxy tepercaya diatur di AppServiceProvider: di sini .env belum dimuat.
        $middleware->web(append: [\App\Http\Middleware\RememberedDevice::class, \App\Http\Middleware\SecureSession::class, \App\Http\Middleware\HandleInertiaRequests::class]);
        $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class, 'email.ok' => \App\Http\Middleware\EnsureEmailConfirmed::class, 'kewenangan' => \App\Http\Middleware\EnsureCapability::class, 'feature' => \App\Http\Middleware\EnsureFeature::class, 'sandi.baru' => \App\Http\Middleware\EnsureRecentPassword::class]);
        // Halaman status publik tidak memakai login; tombol unduhnya harus tetap jalan walau halaman lama terbuka.
        $middleware->validateCsrfTokens(except: ['status/*']);
        // Dibaca sebelum pemeriksaan login, supaya sesi yang habis dibuka lagi dari cookie perangkat.
        $middleware->prependToPriorityList(before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, prepend: \App\Http\Middleware\RememberedDevice::class);
        $middleware->redirectUsersTo('/beranda');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );
        // Unggahan melebihi batas PHP (413) jangan tampil sebagai layar galat Laravel: kembali ke formulir dengan pesan.
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, Request $request) {
            if ($request->is('api/*', 'mcp') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return null;
            }

            return back(303)->with('error', 'Berkas terlalu besar. Batas unggah '.\App\Support\Uploads::label().' per pengiriman; perkecil berkas atau kirim satu per satu.');
        });
        // API dan MCP selalu menjawab JSON singkat berbahasa Indonesia, tanpa jejak kode walau APP_DEBUG menyala.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*', 'mcp')) {
                return null;
            }
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return response()->json(['message' => 'Isian belum lengkap atau tidak sesuai.', 'errors' => $e->errors()], $e->status);
            }
            $status = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getStatusCode() : 500;
            $message = match (true) {
                $status === 413 => 'Berkas terlalu besar. Batas unggah '.\App\Support\Uploads::label().' per pengiriman.',
                $status === 405 => 'Metode ini tidak didukung untuk alamat itu.',
                $status >= 500 => 'Terjadi kesalahan di server portal.',
                default => $e->getMessage() !== '' && ! str_contains($e->getMessage(), 'could not be found') ? $e->getMessage() : 'Tidak ditemukan.',
            };

            return response()->json(['message' => $message], $status);
        });
        // UA-8: 403/404 untuk halaman biasa tampil sebagai halaman berpenjelasan berbahasa Indonesia.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($request->is('api/*', 'mcp') || ! in_array($e->getStatusCode(), [403, 404], true) || ($request->expectsJson() && ! $request->header('X-Inertia')) || ! $request->isMethod('GET')) {
                return null;
            }
            $msg = $e->getMessage();
            $msg = $msg && ! in_array($msg, ['Forbidden', 'This action is unauthorized.', 'Not Found'], true) && ! str_contains($msg, 'No query results') ? $msg : null;

            return \Inertia\Inertia::render('Error', ['status' => $e->getStatusCode(), 'message' => $msg])->toResponse($request)->setStatusCode($e->getStatusCode());
        });
    })->create();
