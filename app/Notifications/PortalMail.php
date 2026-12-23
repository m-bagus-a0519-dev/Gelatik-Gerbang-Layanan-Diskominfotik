<?php

namespace App\Notifications;

use App\Support\Branding;
use App\Support\MailSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email sederhana dari portal: judul, beberapa kalimat, dan satu tombol. Dikirim lewat server yang diatur superadmin. */
class PortalMail extends Notification
{
    /** @param list<string> $lines */
    public function __construct(public string $subject, public array $lines, public ?string $actionLabel = null, public ?string $actionUrl = null, public ?string $closing = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->mailer(MailSettings::mailer())->from(...MailSettings::from())->subject($this->subject)
            ->view(['mail.portal', 'mail.portal-text'], [
                'portal' => Branding::get('name'), 'institution' => Branding::get('institution'), 'title' => $this->subject,
                'lines' => $this->lines, 'actionLabel' => $this->actionLabel, 'actionUrl' => $this->actionUrl, 'closing' => $this->closing,
            ]);
    }
}
