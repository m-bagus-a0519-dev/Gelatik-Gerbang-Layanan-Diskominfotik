<?php

namespace App\Push;

use App\Models\SiteSetting;
use App\Support\MailSettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Setelan notifikasi perangkat yang diatur superadmin: sakelar push, kunci VAPID (dibuat sekali, terenkripsi), dan
 * email cadangan. Kunci FCM untuk aplikasi pembungkus dibaca dari berkas di FCM_CREDENTIALS.
 */
final class PushSettings
{
    /** Penyedia push peramban yang dikenal, supaya portal tidak bisa disuruh mengirim ke alamat sembarang. */
    private const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function enabled(): bool
    {
        return SiteSetting::read('push_aktif') === '1' && SiteSetting::read('push_publik') !== null;
    }

    public static function toggle(bool $on): void
    {
        if ($on && self::privateKey() === null) {
            [$public, $private] = WebPush::generateKeys();
            SiteSetting::putMany(['push_publik' => $public, 'push_privat' => Crypt::encryptString($private)]);
        }
        SiteSetting::putMany(['push_aktif' => $on ? '1' : null]);
    }

    public static function publicKey(): ?string
    {
        return self::enabled() ? SiteSetting::read('push_publik') : null;
    }

    public static function privateKey(): ?string
    {
        $v = SiteSetting::read('push_privat');
        try {
            return $v ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null; // APP_KEY berganti: kunci dibuat ulang saat push dinyalakan lagi.
        }
    }

    public static function emailFallback(): bool
    {
        return SiteSetting::read('email_cadangan') === '1' && MailSettings::configured();
    }

    public static function setEmailFallback(bool $on): void
    {
        SiteSetting::putMany(['email_cadangan' => $on ? '1' : null]);
    }

    public static function allowedEndpoint(string $url): bool
    {
        $p = parse_url($url);
        $host = strtolower($p['host'] ?? '');

        return ($p['scheme'] ?? '') === 'https' && collect(self::HOSTS)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h));
    }
}
