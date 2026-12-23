<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use App\Support\AccountCleanup;
use App\Support\OpdAccounts;
use Illuminate\Http\Request;

/** Tindakan admin website atas akun OPD: verifikasi manual, penunjukan Admin OPD, dan tandai spam (docs/18). */
class OpdAccountController extends Controller
{
    public function verify(User $user)
    {
        abort_unless($user->role === Role::Opd, 404);
        if (OpdAccounts::verify($user, 'admin')) {
            Activity::log(null, 'user_verified', "Akun {$user->email} diverifikasi.", true);
        }

        return back()->with('success', "Akun {$user->name} terverifikasi.");
    }

    /** Bersihkan pendaftar palsu: tanpa permohonan dihapus, yang punya permohonan dinonaktifkan. */
    public function spam(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer'])['ids'];
        $n = AccountCleanup::spam($ids);
        $parts = array_filter([
            $n['deleted'] ? "{$n['deleted']} akun dihapus" : null,
            $n['disabled'] ? "{$n['disabled']} akun dinonaktifkan karena punya permohonan" : null,
            $n['skipped'] ? "{$n['skipped']} dilewati (Admin OPD atau bukan akun OPD)" : null,
        ]);
        Activity::log(null, 'opd_spam', 'Tandai spam: '.implode(', ', $parts).'.', true);

        return back()->with('success', ucfirst(implode(', ', $parts)).'.');
    }

    /** Tunjuk atau cabut Admin OPD, langsung tanpa isian alasan. Admin OPD otomatis terverifikasi. */
    public function admin(Request $request, User $user)
    {
        abort_unless($user->role === Role::Opd, 404);
        $on = $request->validate(['value' => 'required|boolean'])['value'];
        if ($user->is_opd_admin !== (bool) $on) {
            if ($on) {
                OpdAccounts::verify($user, 'admin');
            }
            $user->update(['is_opd_admin' => $on]);
            Activity::log(null, 'opd_admin', "Akun {$user->email} ".($on ? 'ditunjuk sebagai' : 'dicabut dari')." Admin OPD {$user->opd?->name}.", true);
        }

        return back()->with('success', $on ? "{$user->name} sekarang Admin OPD {$user->opd?->name}." : "{$user->name} bukan lagi Admin OPD.");
    }
}
