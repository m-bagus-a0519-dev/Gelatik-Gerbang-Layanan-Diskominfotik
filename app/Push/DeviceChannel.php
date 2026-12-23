<?php

namespace App\Push;

use App\Models\User;
use App\Notifications\PortalNotification;
use Illuminate\Support\Facades\DB;

/** Kanal kedua PortalNotification: setelah notifikasi web tersimpan, kabar singkatnya dikirim ke perangkat pengguna. */
class DeviceChannel
{
    public function send(object $notifiable, PortalNotification $n): void
    {
        if (! $notifiable instanceof User || ! (PushSettings::enabled() || Fcm::ready() || PushSettings::emailFallback())) {
            return;
        }
        // Dikirim sesudah respons, supaya server push atau email yang lambat tidak menahan layar petugas.
        $job = ['user' => $notifiable->id, 'title' => $n->pushTitle(), 'body' => $n->pushBody(), 'url' => "/notifikasi/{$n->id}", 'important' => $n->important];
        DB::afterCommit(fn () => PushSender::queue($job));
    }
}
