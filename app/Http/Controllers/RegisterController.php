<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\RegisterRequest;
use App\Models\Activity;
use App\Models\Opd;
use App\Models\User;
use App\Support\AccountMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/** Pendaftaran mandiri akun OPD dan konfirmasi emailnya (docs/18 §3). Rute daftar hanya ada bila sakelarnya aktif. */
class RegisterController extends Controller
{
    public function create()
    {
        return Inertia::render('Auth/Register', ['opds' => Opd::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(RegisterRequest $request)
    {
        $u = User::create($request->safe()->only(['name', 'email', 'phone', 'opd_id', 'nip', 'title', 'password']) + ['role' => Role::Opd])->refresh();
        Auth::login($u);
        $request->session()->regenerate();
        Activity::log(null, 'user_registered', "Pendaftaran mandiri akun OPD ({$u->opd->name}).", true);

        return $this->sent(AccountMail::confirmation($u), redirect('/konfirmasi-email'));
    }

    public function notice(Request $request)
    {
        $u = $request->user();

        return $u->email_verified_at ? redirect('/beranda') : Inertia::render('Auth/ConfirmEmail', ['email' => $u->email]);
    }

    public function resend(Request $request)
    {
        $u = $request->user();

        return $u->email_verified_at ? redirect('/beranda') : $this->sent(AccountMail::confirmation($u), back());
    }

    /** Tautan dari email; bisa dibuka di perangkat lain tanpa masuk lebih dulu. */
    public function confirm(Request $request, User $user, string $hash)
    {
        $next = Auth::check() ? '/beranda' : '/login';
        if (! $request->hasValidRelativeSignature() || ! hash_equals(sha1($user->email), $hash)) {
            return redirect($next)->with('error', 'Tautan konfirmasi tidak berlaku lagi. Masuk, lalu tekan Kirim ulang.');
        }
        if (! $user->email_verified_at) {
            $user->update(['email_verified_at' => now()]);
            Activity::log(null, 'email_confirmed', "Akun {$user->email} mengonfirmasi emailnya.", true);
        }

        return redirect($next)->with('success', 'Email terkonfirmasi. Anda bisa mengajukan layanan.');
    }

    private function sent(bool $ok, $response)
    {
        return $ok
            ? $response->with('success', 'Tautan konfirmasi dikirim ke email Anda.')
            : $response->with('error', 'Email konfirmasi gagal dikirim. Coba kirim ulang beberapa saat lagi, atau hubungi admin.');
    }
}
