<?php

use Illuminate\Support\Facades\Route;
use Modules\Ai\Http\Controllers\AiGuideController;

Route::middleware(['auth', 'kewenangan:layanan.kelola'])->prefix('penyusun')->group(function () {
    Route::get('/panduan-ai', [AiGuideController::class, 'index']);
    Route::get('/{service}/versi/{version}/panduan-ai', [AiGuideController::class, 'forVersion']);
});
