<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pertanyaan atau teguran pimpinan ke tim atas satu permohonan, beserta jawabannya. */
class Inquiry extends Model
{
    protected $guarded = [];

    protected $casts = ['answered_at' => 'datetime', 'team_id' => 'integer'];

    public function sender()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function answerer()
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
