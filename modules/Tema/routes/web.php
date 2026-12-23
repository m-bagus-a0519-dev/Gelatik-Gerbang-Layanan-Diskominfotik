<?php

use Illuminate\Support\Facades\Route;
use Modules\Tema\ThemeController;

Route::middleware(['auth', 'email.ok', 'kewenangan:tampilan.kelola'])->group(function () {
    Route::get('/admin/tema', [ThemeController::class, 'edit']);
    Route::put('/admin/tema', [ThemeController::class, 'update']);
    Route::get('/admin/tema/pratinjau', [ThemeController::class, 'preview']);
});
