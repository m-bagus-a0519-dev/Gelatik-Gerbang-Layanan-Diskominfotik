<?php

namespace App\Support;

use App\Models\RequestLink;
use App\Models\ServiceRequest;
use Illuminate\Support\Str;

/** Satu tautan per permohonan tanpa akun: dibuat, diganti (tautan lama mati), dicabut, dan dicari dari tokennya. */
final class RequestLinks
{
    /** Buat tautan baru atau ganti yang lama. Permohonan berakun tidak punya tautan umum: pemohonnya login. */
    public static function issue(ServiceRequest $r): RequestLink
    {
        abort_if($r->user_id !== null, 422, 'Permohonan berakun tidak memakai tautan umum.');
        $token = Str::random(48);

        return RequestLink::updateOrCreate(['service_request_id' => $r->id],
            ['token' => $token, 'token_hash' => hash('sha256', $token), 'revoked_at' => null]);
    }

    public static function find(string $token): ?RequestLink
    {
        return RequestLink::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
    }

    public static function url(RequestLink $l): string
    {
        return url("/status/{$l->token}");
    }
}
