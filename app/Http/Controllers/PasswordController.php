<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\Passwords;
use Illuminate\Http\Request;

/** Pengguna mengganti kata sandinya sendiri dari menu akun. */
class PasswordController extends Controller
{
    public function update(Request $request)
    {
        $d = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:8|max:200|confirmed|different:current_password',
        ], [
            'current_password.current_password' => 'Kata sandi lama salah.',
            'password.confirmed' => 'Ulangan kata sandi tidak sama.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang lama.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);
        $u = $request->user();
        $u->update(['password' => $d['password']]);
        Passwords::endOtherSessions($u, $request->session()->getId());
        Activity::log(null, 'password_changed', "{$u->name} mengganti kata sandinya.", true);

        return back()->with('success', 'Kata sandi diganti. Perangkat lain sudah dikeluarkan.');
    }
}
