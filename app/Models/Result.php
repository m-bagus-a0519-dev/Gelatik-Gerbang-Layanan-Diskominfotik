<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Hasil resmi satu fase (berkas atau tautan) yang dikirim Tim Verifikasi. */
class Result extends Model
{
    protected $guarded = [];

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
