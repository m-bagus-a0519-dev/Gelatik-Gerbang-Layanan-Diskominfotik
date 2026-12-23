<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Support\AccountMail;
use App\Support\Passwords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

use function Illuminate\Support\defer;

/** Lupa kata sandi lewat email untuk semua jenis akun (docs/18 §3). */
class PasswordResetController extends Controller
{
    public function create()
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    /** Jawabannya selalu sama, dan emailnya dikirim sesudah halaman terkirim, supaya tidak ketahuan email mana yang terdaftar. */
    public function send(Request $request)
    {
        $email = mb_strtolower(trim($request->validate(['email' => 'required|email'])['email']));
        defer(fn () => Password::sendResetLink(['email' => $email, 'is_active' => true], fn (User $u, string $token) => AccountMail::resetPassword($u, $token)));

        return back()->with('success', 'Bila email itu terdaftar, tautan untuk membuat kata sandi baru segera dikirim. Periksa juga folder spam.');
    }

    public function edit(Request $request, string $token)
    {
        return Inertia::render('Auth/ResetPassword', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request)
    {
        $d = $request->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => 'required|string|min:8|max:200|confirmed'], [
            'password.min' => 'Kata sandi minimal 8 karakter.', 'password.confirmed' => 'Ulangan kata sandi tidak sama.',
        ]);
        $status = Password::reset($d + ['is_active' => true], function (User $u, string $password) {
            // Tautan ini hanya sampai ke pemilik kotak surat, jadi emailnya sekaligus terkonfirmasi.
            $u->update(['password' => $password, 'email_verified_at' => $u->email_verified_at ?? now()]);
            Passwords::endOtherSessions($u);
            Activity::log(null, 'password_reset', "Kata sandi {$u->email} dibuat ulang lewat email.", true);
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['password' => 'Tautan ini tidak berlaku lagi. Minta tautan baru lewat Lupa kata sandi.']);
        }

        return redirect('/login')->with('success', 'Kata sandi baru tersimpan. Silakan masuk.');
    }
}
