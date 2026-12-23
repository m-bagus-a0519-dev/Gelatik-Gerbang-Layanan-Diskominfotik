<?php

namespace Modules\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use Illuminate\Support\Str;
use Modules\Api\Support\Webhooks;

/** Tombol "Kirim kabar uji" di halaman Akses API. */
class WebhookTestController extends Controller
{
    public function __invoke(ApiKey $key)
    {
        abort_unless($key->webhook_url && ! $key->revoked_at, 422);
        $error = Webhooks::post($key, ['id' => (string) Str::uuid(), 'kejadian' => 'uji', 'waktu' => now()->toIso8601String(), 'tiket' => null, 'contact_ref' => null,
            'external_ref' => null, 'pesan' => 'Kabar uji dari portal.', 'tautan' => url('/'), 'perlu_login' => false]);
        $key->update(['webhook_error' => $error, 'webhook_failed_at' => $error ? now() : null]);

        return $error ? back()->with('error', "Kabar uji gagal. {$error}") : back()->with('success', 'Kabar uji diterima server bot.');
    }
}
