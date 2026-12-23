<?php

namespace Modules\Api\Models;

use App\Models\ApiKey;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Model;

/** Satu kabar untuk bot; next_attempt_at kosong berarti sudah terkirim atau sudah berhenti dicoba. */
class Webhook extends Model
{
    protected $table = 'api_webhooks';

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'attempts' => 'integer', 'next_attempt_at' => 'datetime', 'delivered_at' => 'datetime', 'failed_at' => 'datetime'];

    public function key()
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
