<?php

namespace App\Notifications;

use App\Push\DeviceChannel;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi dalam portal, sekaligus kabar singkat ke perangkat (docs/14 §4). Judul dan isi lengkap hanya ada di portal;
 * ke perangkat dan email hanya $push (jenis kejadian) dan $context (nomor tiket dan nama layanan).
 */
class PortalNotification extends Notification
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $url = null,
        public string $tone = 'info',
        public ?string $push = null,
        public ?string $context = null,
        public bool $important = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', DeviceChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'tone' => $this->tone];
    }

    public function pushTitle(): string
    {
        return $this->push ?? 'Ada kabar baru';
    }

    public function pushBody(): string
    {
        return $this->context ?? 'Buka portal untuk membacanya';
    }
}
