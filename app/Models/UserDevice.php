<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu perangkat yang boleh tetap masuk: aplikasi web terpasang (docs/14 §7) atau aplikasi HP lewat API (docs/22 §3). */
class UserDevice extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'access_hash'];

    protected $casts = ['user_id' => 'integer', 'api_key_id' => 'integer', 'needs_password' => 'boolean', 'last_seen_at' => 'datetime',
        'expires_at' => 'datetime', 'access_expires_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function key()
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}
