<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Keadaan satu fase pada satu permohonan (pending/waiting_opd/open/done/stopped). */
class RequestPhase extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['opened_at' => 'datetime', 'reminded_at' => 'datetime', 'completed_at' => 'datetime', 'position' => 'integer'];

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
