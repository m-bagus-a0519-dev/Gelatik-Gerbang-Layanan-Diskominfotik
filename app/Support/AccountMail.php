<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\PortalMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/** Email akun: konfirmasi alamat pendaftar dan tautan kata sandi baru (docs/18 §3). */
final class AccountMail
{
    public const CONFIRM_HOURS = 24;

    /** @return bool false bila server email menolak; pengguna bisa meminta kirim ulang */
    public static function confirmation(User $u): bool
    {
        $path = URL::temporarySignedRoute('email.confirm', now()->addHours(self::CONFIRM_HOURS), ['user' => $u->id, 'hash' => sha1($u->email)], absolute: false);

        return self::send($u, new PortalMail('Konfirmasi email Anda', [
            "Halo {$u->name},", 'Tekan tombol di bawah untuk mengaktifkan akun Anda. Setelah itu Anda bisa mengajukan layanan.',
        ], 'Konfirmasi email', self::link($path), 'Tautan berlaku '.self::CONFIRM_HOURS.' jam. Abaikan email ini bila Anda tidak mendaftar.'));
    }

    public static function resetPassword(User $u, string $token): bool
    {
        $minutes = config('auth.passwords.users.expire');

        return self::send($u, new PortalMail('Buat kata sandi baru', [
            "Halo {$u->name},", 'Kami menerima permintaan untuk mengganti kata sandi akun Anda.',
        ], 'Buat kata sandi baru', self::link('/sandi/baru/'.$token.'?email='.urlencode($u->email)), "Tautan berlaku {$minutes} menit. Abaikan email ini bila Anda tidak memintanya; kata sandi Anda tidak berubah."));
    }

    private static function send(User $u, PortalMail $mail): bool
    {
        try {
            $u->notifyNow($mail);

            return true;
        } catch (Throwable $e) {
            Log::warning('Email akun gagal dikirim: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Alamat di email produksi selalu dari APP_URL, bukan dari alamat permintaan, supaya header Host palsu tidak bisa
     * mengarahkan tautan kata sandi ke situs lain.
     */
    private static function link(string $path): string
    {
        return rtrim(app()->isProduction() ? (string) config('app.url') : url('/'), '/').$path;
    }
}
