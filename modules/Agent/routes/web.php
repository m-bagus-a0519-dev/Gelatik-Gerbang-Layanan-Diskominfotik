<?php

use Illuminate\Support\Facades\Route;
use Modules\Agent\Http\Controllers\AssistantController;
use Modules\Agent\Http\Controllers\ModelSettingsController;

Route::middleware(['auth', 'email.ok'])->group(function () {
    Route::post('/asisten', AssistantController::class)->middleware('throttle:20,1');
    Route::middleware('kewenangan:sistem.konfigurasi')->group(function () {
        Route::put('/admin/asisten', [ModelSettingsController::class, 'update']);
        Route::post('/admin/asisten/uji', [ModelSettingsController::class, 'test'])->middleware('throttle:10,1');
    });
});
