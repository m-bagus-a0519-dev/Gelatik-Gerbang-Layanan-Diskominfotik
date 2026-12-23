<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Definisi kartu dalam paket tim: jenis, waktu tampil, dan komponen isian. */
class Card extends Model
{
    protected $guarded = [];

    protected $casts = ['components' => 'array', 'package_id' => 'integer'];

    public function package()
    {
        return $this->belongsTo(Package::class);
    }
}
