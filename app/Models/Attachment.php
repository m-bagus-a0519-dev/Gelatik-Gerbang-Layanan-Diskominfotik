<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Berkas yang diunggah OPD pada sebuah kartu. Diunduh lewat FileController yang mengecek hak. */
class Attachment extends Model
{
    protected $guarded = [];

    protected $casts = ['card_instance_id' => 'integer', 'service_request_id' => 'integer'];
}
