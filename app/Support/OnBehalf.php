<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;

/**
 * Siapa mewakili OPD (docs/20): menginput surat resmi, mengisi formulir atas nama OPD, dan mengelola tautan pemohon.
 * Superadmin tidak termasuk penginput dan pengisi, karena ia tidak bertindak sebagai OPD.
 */
final class OnBehalf
{
    /** Menginput permohonan dari surat resmi: Tim Verifikasi dan admin website. */
    public static function canEnter(User $u): bool
    {
        return $u->role === Role::AdminWeb || $u->isVerifier();
    }

    /** Tombol "Ajukan dari surat" hanya berguna bila ada layanan yang jalur suratnya nyala. */
    public static function canEnterNow(User $u): bool
    {
        return self::canEnter($u) && self::services()->exists();
    }

    public static function services()
    {
        return Service::where('is_active', true)->whereNotNull('active_version_id')->where('allow_letter', true);
    }

    /** Mengisi formulir atas nama OPD: Tim Verifikasi, pada permohonan tanpa akun atau layanan yang jalur suratnya nyala. */
    public static function represents(User $u, ServiceRequest $r): bool
    {
        return $r->status !== 'draft' && ($r->user_id === null || $r->service->allow_letter) && $u->isVerifier();
    }

    /** Menangani titipan berkas dari bot: Tim Verifikasi, admin website, dan superadmin. */
    public static function handlesIntakes(User $u): bool
    {
        return self::canEnter($u) || $u->isSuperadmin();
    }

    public static function managesLink(User $u, ServiceRequest $r): bool
    {
        return $r->user_id === null && (self::canEnter($u) || $u->isSuperadmin());
    }

    /** Email dan nomor HP kontak: yang mewakili OPD, superadmin, dan Admin OPD-nya sendiri. */
    public static function seesContact(User $u, ServiceRequest $r): bool
    {
        return self::canEnter($u) || $u->isSuperadmin() || OpdAccounts::handles($u, $r);
    }
}
