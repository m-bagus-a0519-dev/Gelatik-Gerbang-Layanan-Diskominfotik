<?php

namespace Modules\Aplikasi\Support;

use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Routing\Route;

/**
 * Paket fitur kunci aplikasi (docs/22 §2): menentukan rute web mana yang boleh dipanggil. Ini hanya batas aplikasinya;
 * hak penggunanya tetap diperiksa oleh kode web yang sama. Rute baru yang belum didaftarkan di sini hanya untuk "penuh".
 */
final class Packages
{
    /** Rute "METODE alamat" per paket. Tanda * mencakup semua kelanjutannya; metode * berarti semua metode. */
    private const ROUTES = [
        'umum' => ['* akun/*', '* notifikasi*', 'GET permohonan', 'GET permohonan/{serviceRequest}', 'GET permohonan/{serviceRequest}/ekspor',
            'GET lampiran/*', 'GET hasil/*', 'GET keluaran/*', 'GET template/*', 'GET pemberitahuan*'],
        'opd' => ['* layanan*', 'POST kartu/{card}/respons', 'POST permohonan/{serviceRequest}/batalkan', 'POST pemberitahuan/{announcement}/terima'],
        'tim' => ['* tahap/*', '* item/*', '* kartu/*', '* hasil/*', '* titipan*', '* ajukan-surat*', '* permohonan/{serviceRequest}/tautan', 'GET permohonan/{serviceRequest}/surat',
            'POST permohonan/{serviceRequest}/tidak-dilanjutkan', 'POST permohonan/{serviceRequest}/batalkan', 'POST pertanyaan/*', '* pemberitahuan*', 'GET tim', 'GET paket*'],
        'pemantauan' => ['POST permohonan/{serviceRequest}/pertanyaan', 'GET tim', 'GET paket*'],
        'administrasi' => ['* penyusun*', '* admin/*', '* tim*', '* paket*', '* pemberitahuan*'],
    ];

    public static function allows(ApiKey $key, User $user, Route $route): bool
    {
        $packages = $key->packages ?? [];
        if (in_array('penuh', $packages, true)) {
            return true;
        }
        // Beranda berisi ringkasan menurut pekerjaan akunnya, jadi mengikuti paket pekerjaan itu.
        if ($route->uri() === 'beranda') {
            return $user->role === Role::Opd ? in_array('opd', $packages, true) : array_diff($packages, ['opd']) !== [];
        }
        foreach (['umum', ...$packages] as $p) {
            foreach (self::ROUTES[$p] ?? [] as $rule) {
                [$method, $path] = explode(' ', $rule);
                if (($method === '*' || in_array($method, $route->methods(), true)) && (str_ends_with($path, '*') ? str_starts_with($route->uri(), rtrim($path, '*')) : $route->uri() === $path)) {
                    return true;
                }
            }
        }

        return false;
    }
}
