<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Berkas yang diunggah OPD pada sebuah kartu. Diunduh lewat FileController yang mengecek hak. */
class Attachment extends Model
{
    protected $guarded = [];

    protected $casts = ['card_instance_id' => 'integer', 'service_request_id' => 'integer'];

    public function card(): BelongsTo
    {
        return $this->belongsTo(CardInstance::class, 'card_instance_id');
    }
}
