<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Pembersihan pendaftaran mandiri: tandai spam dan pendaftar yang tidak pernah mengonfirmasi emailnya (docs/18 §3). */
final class AccountCleanup
{
    public const UNCONFIRMED_DAYS = 7;

    /**
     * Akun tanpa permohonan dihapus; yang punya permohonan dinonaktifkan. Admin OPD dilewati: cabut dulu penunjukannya.
     *
     * @param  list<int>  $ids
     * @return array{deleted: int, disabled: int, skipped: int}
     */
    public static function spam(array $ids): array
    {
        $out = ['deleted' => 0, 'disabled' => 0, 'skipped' => count(array_unique($ids))];
        foreach (User::withCount('requests')->whereIn('id', $ids)->where('role', Role::Opd->value)->where('is_opd_admin', false)->get() as $u) {
            $out['skipped']--;
            if ($u->requests_count > 0) {
                $u->update(['is_active' => false]);
                $out['disabled']++;
            } else {
                self::delete($u);
                $out['deleted']++;
            }
        }

        return $out;
    }

    /** @return int jumlah pendaftar yang dihapus */
    public static function unconfirmed(): int
    {
        $old = User::where('role', Role::Opd->value)->whereNull('email_verified_at')->where('created_at', '<', now()->subDays(self::UNCONFIRMED_DAYS))->doesntHave('requests')->get();
        $old->each(fn (User $u) => self::delete($u));

        return $old->count();
    }

    /** Hapus akun beserta jejak yang memuat data pribadinya; catatan jumlahnya ditulis pemanggil. */
    private static function delete(User $u): void
    {
        DB::transaction(function () use ($u) {
            $u->notifications()->delete();
            Activity::whereNull('service_request_id')->where('user_id', $u->id)->delete();
            Activity::whereIn('action', ['email_confirmed', 'user_verified', 'password_reset'])->get()
                ->filter(fn (Activity $a) => str_contains($a->description, " {$u->email} "))->each->delete();
            DB::table('sessions')->where('user_id', $u->id)->delete();
            DB::table('password_reset_tokens')->where('email', $u->email)->delete();
            $u->delete();
        });
    }
}
