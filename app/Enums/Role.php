<?php

namespace App\Enums;

/**
 * Jenis akun (lima). Pekerjaan pegawai dinas ditentukan keanggotaan timnya (App\Models\TeamMembership): anggota
 * Tim Verifikasi memverifikasi, anggota tim/sub-tim layanan mengerjakan tahap, koordinator memantau.
 * Superadmin di atas semua peran internal, tetapi tidak bisa bertindak sebagai OPD.
 */
enum Role: string
{
    case Superadmin = 'superadmin';
    case Pimpinan = 'pimpinan';   // Pengarah / Penanggung Jawab / Ketua: melihat semua
    case AdminWeb = 'admin_web';  // Bidang Tata Kelola SPBE: menyusun layanan dinas, mengelola akun dan tim
    case Pegawai = 'pegawai';     // Pegawai dinas: anggota dan/atau koordinator satu atau beberapa tim
    case Opd = 'opd';             // Operator OPD

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::Pimpinan => 'Pimpinan',
            self::AdminWeb => 'Admin website',
            self::Pegawai => 'Pegawai dinas',
            self::Opd => 'Operator OPD',
        };
    }

    public function isInternal(): bool
    {
        return $this !== self::Opd;
    }
}
