<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Kata sandi awal acak yang mudah dieja, dan pengakhiran sesi lain setelah sandi berganti. */
final class Passwords
{
    private const WORDS = [
        'kopi', 'siger', 'tapis', 'gajah', 'lada', 'damar', 'krui', 'rusa', 'pantai', 'bukit', 'sungai', 'langit', 'bintang',
        'mentari', 'pelangi', 'kelapa', 'cengkih', 'melati', 'anggrek', 'kenanga', 'perahu', 'layar', 'dermaga', 'mutiara',
        'karang', 'ombak', 'pasir', 'hutan', 'lembah', 'telaga', 'embun', 'angin', 'awan', 'hujan', 'padi', 'jagung', 'nanas',
        'pisang', 'durian', 'manggis', 'rotan', 'bambu', 'jati', 'meranti', 'elang', 'merak', 'kancil', 'lebah', 'kunang',
        'rembulan', 'fajar', 'senja', 'gerbang', 'jembatan', 'menara', 'lentera', 'payung', 'tenun', 'songket', 'gamelan',
        'suling', 'rebana', 'pena', 'kertas',
    ];

    public static function random(): string
    {
        $w = array_map(fn () => self::WORDS[random_int(0, count(self::WORDS) - 1)], range(1, 3));

        return implode('-', $w).'-'.random_int(1000, 9999);
    }

    /** Keluarkan akun ini dari perangkat lain; sesi yang sedang dipakai (bila ada) tetap hidup. */
    public static function endOtherSessions(User $user, ?string $keepSessionId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))->delete();
        }
    }
}
