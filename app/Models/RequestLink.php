<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tautan status dan hasil satu permohonan tanpa akun. Token disimpan terenkripsi agar bisa disalin lagi; dicari lewat hash-nya. */
class RequestLink extends Model
{
    protected $guarded = [];

    protected $hidden = ['token', 'token_hash'];

    protected $casts = ['token' => 'encrypted', 'revoked_at' => 'datetime', 'service_request_id' => 'integer'];

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
