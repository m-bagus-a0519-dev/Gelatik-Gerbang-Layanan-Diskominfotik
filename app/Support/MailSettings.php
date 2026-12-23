<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Konfigurasi email keluar yang diatur superadmin (docs/18 §3), disimpan di site_settings; sandinya terenkripsi.
 * Belum diisi = memakai MAIL_* di .env (bawaan "log", jadi email hanya tertulis di storage/logs).
 */
final class MailSettings
{
    public const ENCRYPTIONS = ['tls' => 'STARTTLS (umumnya port 587)', 'ssl' => 'SSL/TLS (umumnya port 465)', 'none' => 'Tanpa enkripsi'];

    private const FIELDS = ['host', 'port', 'encryption', 'username', 'from_address', 'from_name'];

    /** Nilai untuk formulir. Sandi tidak pernah ikut, hanya tanda sudah tersimpan atau belum. */
    public static function forForm(): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = SiteSetting::read("mail_{$f}") ?? '';
        }

        return ['encryption' => $out['encryption'] ?: 'tls', 'port' => $out['port'] ?: '587'] + $out
            + ['has_password' => SiteSetting::read('mail_password') !== null, 'tested_at' => self::testedAt()];
    }

    public static function save(array $d): void
    {
        $rows = [];
        foreach (self::FIELDS as $f) {
            $rows["mail_{$f}"] = trim((string) ($d[$f] ?? '')) ?: null;
        }
        if (filled($d['password'] ?? null)) {
            $rows['mail_password'] = Crypt::encryptString($d['password']);
        } elseif (! $rows['mail_username']) {
            $rows['mail_password'] = null;
        }
        // Setelan berubah: hasil uji sebelumnya tidak berlaku lagi.
        SiteSetting::putMany($rows + ['mail_tested_at' => null]);
        Mail::purge('portal');
    }

    public static function configured(): bool
    {
        return SiteSetting::read('mail_host') !== null && SiteSetting::read('mail_from_address') !== null;
    }

    public static function testedAt(): ?string
    {
        return SiteSetting::read('mail_tested_at');
    }

    public static function markTested(): void
    {
        SiteSetting::putMany(['mail_tested_at' => now()->toIso8601String()]);
    }

    /** Nama mailer untuk semua email portal; menyiapkan config-nya dari setelan superadmin bila sudah diisi. */
    public static function mailer(): string
    {
        if (! self::configured()) {
            return config('mail.default');
        }
        $enc = SiteSetting::read('mail_encryption', 'tls');
        config(['mail.mailers.portal' => [
            'transport' => 'smtp',
            'scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
            'host' => SiteSetting::read('mail_host'),
            'port' => (int) SiteSetting::read('mail_port', '587'),
            'username' => SiteSetting::read('mail_username'),
            'password' => self::password(),
            'timeout' => 15,
            'require_tls' => $enc === 'tls',
            'auto_tls' => $enc !== 'none',
        ]]);

        return 'portal';
    }

    /** @return array{0: string, 1: string} alamat dan nama pengirim */
    public static function from(): array
    {
        return [
            SiteSetting::read('mail_from_address') ?? (string) config('mail.from.address'),
            SiteSetting::read('mail_from_name') ?? Branding::get('name'),
        ];
    }

    private static function password(): ?string
    {
        $v = SiteSetting::read('mail_password');
        try {
            return $v ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null; // APP_KEY berganti: sandi perlu diisi ulang.
        }
    }
}
