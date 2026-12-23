<?php

use Illuminate\Support\Facades\Route;
use Modules\Api\Http\Controllers\WebhookTestController;

Route::middleware(['auth', 'email.ok', 'kewenangan:api.kelola'])->post('/admin/akses-api/{key}/uji-webhook', WebhookTestController::class);
