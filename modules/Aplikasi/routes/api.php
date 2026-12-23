<?php

use Illuminate\Support\Facades\Route;
use Modules\Aplikasi\Http\Controllers\MirrorController;
use Modules\Aplikasi\Http\Controllers\SessionController;

// Cukup kunci aplikasi: identitas portal, masuk, dan penyegaran token.
Route::get('/info', [SessionController::class, 'info']);
Route::post('/masuk', [SessionController::class, 'login'])->middleware('throttle:30,1');
Route::post('/segarkan', [SessionController::class, 'refresh'])->middleware('throttle:30,1');

// Kunci aplikasi dan token pengguna.
Route::middleware('aplikasi.masuk')->group(function () {
    Route::get('/saya', [SessionController::class, 'me']);
    Route::get('/fitur', [MirrorController::class, 'index']);
    Route::post('/keluar', [SessionController::class, 'logout']);
    // Semua fitur lain memakai alamat yang sama dengan web, mis. /permohonan/5 atau /tahap/12/complete.
    Route::any('/{jalur}', [MirrorController::class, 'handle'])->where('jalur', '.*');
});
