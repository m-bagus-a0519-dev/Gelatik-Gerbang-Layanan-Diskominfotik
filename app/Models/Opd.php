<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Organisasi Perangkat Daerah pemohon layanan. */
class Opd extends Model
{
    protected $guarded = [];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
