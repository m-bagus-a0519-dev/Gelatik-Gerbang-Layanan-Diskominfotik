<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Tingkat akses akun OPD (docs/18 §1): siapa menangani permohonan, siapa menerima kabar, dan tanda verifikasinya. */
final class OpdAccounts
{
    /**
     * Satu aturan untuk melihat, mengisi, membatalkan, mengunduh, dan data rahasia: OPD sama, dan Admin OPD atau pemohonnya.
     * Versi kuerinya di scopeRequests(); ubah keduanya bersamaan.
     */
    public static function handles(User $u, ServiceRequest $r): bool
    {
        return $u->role === Role::Opd && $u->opd_id !== null && $u->opd_id === $r->opd_id
            && ($u->is_opd_admin || $u->id === $r->user_id);
    }

    public static function scopeRequests(Builder $q, User $u): Builder
    {
        return $q->where('opd_id', $u->opd_id ?? 0)->when(! $u->is_opd_admin, fn ($w) => $w->where('user_id', $u->id));
    }

    /** Penerima kabar permohonan di sisi OPD: pemohon (selama masih di OPD itu) dan semua Admin OPD. */
    public static function recipients(ServiceRequest $r): Builder
    {
        return User::where('role', Role::Opd->value)->where('opd_id', $r->opd_id)->where('is_active', true)
            ->where(fn ($w) => $w->where('is_opd_admin', true)->orWhere('id', $r->user_id));
    }

    /** Pemberitahuan dinas dibaca dan dikonfirmasi Admin OPD dan akun terverifikasi. */
    public static function readsAnnouncements(User $u): bool
    {
        return $u->role === Role::Opd && $u->opd_id !== null && ($u->is_opd_admin || $u->verified_at !== null);
    }

    /** @return bool true bila akun baru saja menjadi terverifikasi */
    public static function verify(User $u, string $via): bool
    {
        if ($u->role !== Role::Opd || $u->verified_at) {
            return false;
        }

        return $u->update(['verified_at' => now(), 'verified_via' => $via]);
    }

    /** @return ?array{key: string, label: string, tone: string} label akun OPD di sisi pengelola dan tim */
    public static function level(User $u): ?array
    {
        [$key, $label, $tone] = match (true) {
            $u->role !== Role::Opd => [null, null, null],
            ! $u->email_verified_at => ['unconfirmed', 'Email belum dikonfirmasi', 'slate'],
            $u->is_opd_admin => ['admin', 'Admin OPD', 'gold'],
            $u->verified_at !== null => ['verified', 'Terverifikasi', 'green'],
            default => ['unverified', 'Belum terverifikasi', 'amber'],
        };

        return $key ? compact('key', 'label', 'tone') : null;
    }
}
