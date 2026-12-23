<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan satu panggilan API atau alat agen: kunci, akun, permohonan, dan tingkat data yang disentuh. */
class ApiCall extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];
}
