<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Akun contoh di portal uji (docs/27): kata sandi acak per akun, supaya sandi contoh yang tertulis di README tidak berlaku. */
final class TrialAccounts
{
    /** Akhiran email akun contoh dari DatabaseSeeder. Akun lain (mis. pegawai yang ikut menguji) tidak disentuh. */
    public const DOMAIN = '@spbe.test';

    /** Tulis daftar akun dan sandi barunya ke berkas CSV yang hanya bisa dibaca pemiliknya. Mengembalikan jumlah akun. */
    public static function randomize(string $file): int
    {
        $handle = file_exists($file) ? false : @fopen($file, 'x');
        if (! $handle) {
            throw new RuntimeException("Berkas {$file} sudah ada atau foldernya tidak bisa ditulis.");
        }
        chmod($file, 0600);
        $users = User::where('email', 'like', '%'.self::DOMAIN)->orderBy('role')->orderBy('name')->get();
        DB::transaction(function () use ($users, $handle) {
            fputcsv($handle, ['Nama', 'Jenis akun', 'Email', 'Kata sandi'], escape: '');
            foreach ($users as $u) {
                $password = Passwords::random();
                $u->update(['password' => $password]);
                Devices::revokeAll($u);
                Passwords::endOtherSessions($u);
                fputcsv($handle, [$u->name, $u->role->label(), $u->email, $password], escape: '');
            }
            Activity::log(null, 'trial_passwords', "Kata sandi {$users->count()} akun contoh diacak.", true);
        });
        fclose($handle);

        return $users->count();
    }
}
