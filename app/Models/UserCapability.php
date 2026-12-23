<?php

namespace App\Models;

use App\Enums\Capability;
use Illuminate\Database\Eloquent\Model;

/** Kewenangan tambahan yang diberikan superadmin ke satu akun admin website (docs/19). */
class UserCapability extends Model
{
    protected $guarded = [];

    protected $casts = ['capability' => Capability::class, 'user_id' => 'integer', 'granted_by' => 'integer'];
}
