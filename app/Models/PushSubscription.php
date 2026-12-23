<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Alamat pengiriman notifikasi satu perangkat: langganan Web Push peramban, atau token FCM aplikasi Android/iOS. */
class PushSubscription extends Model
{
    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'user_device_id' => 'integer', 'last_used_at' => 'datetime'];
}
