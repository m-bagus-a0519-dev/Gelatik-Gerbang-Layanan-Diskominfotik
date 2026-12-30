<?php

use Illuminate\Support\Facades\Route;
use Modules\Api\Http\Controllers\CatalogController;
use Modules\Api\Http\Controllers\ReadController;
use Modules\Api\Http\Controllers\SubmissionController;

// Angka di "kunci:" adalah tingkat izin (docs/21 §3 dan §7).
Route::middleware('kunci:1')->group(function () {
    Route::get('/layanan', [CatalogController::class, 'index']);
    Route::get('/layanan/{kode}', [CatalogController::class, 'show']);
    Route::get('/layanan/{kode}/templat/{id}', [CatalogController::class, 'template'])->whereNumber('id');
    Route::get('/opd', [CatalogController::class, 'opds']);
});
Route::middleware('kunci:2')->post('/pengajuan', [SubmissionController::class, 'store']);
Route::middleware('kunci:3')->group(function () {
    Route::get('/pengajuan/{tiket}', [SubmissionController::class, 'show']);
    Route::post('/pengajuan/{tiket}/jawaban', [SubmissionController::class, 'answer']);
});
Route::middleware('kunci:4')->get('/permohonan', [ReadController::class, 'index']);
Route::middleware('kunci:5')->get('/permohonan/{id}', [ReadController::class, 'show'])->whereNumber('id');
Route::middleware('kunci:6')->group(function () {
    Route::get('/permohonan/{id}/berkas/{berkas}', [ReadController::class, 'attachment'])->whereNumber(['id', 'berkas']);
    Route::get('/permohonan/{id}/hasil', [ReadController::class, 'results'])->whereNumber('id');
    Route::get('/permohonan/{id}/hasil/{hasil}', [ReadController::class, 'resultFile'])->whereNumber(['id', 'hasil']);
    Route::get('/permohonan/{id}/hasil/{hasil}/lampiran/{lampiran}', [ReadController::class, 'resultAttachment'])->whereNumber(['id', 'hasil', 'lampiran']);
});
