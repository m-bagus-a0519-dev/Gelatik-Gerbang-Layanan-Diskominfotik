<?php

namespace App\Enums;

/**
 * Kewenangan pengelolaan (docs/19). Superadmin punya semuanya; admin website punya bawaan ditambah yang diwariskan
 * superadmin. Pegawai, pimpinan, dan OPD tidak memakai kewenangan ini.
 */
enum Capability: string
{
    case Services = 'layanan.kelola';
    case TeamTasks = 'tugas_tim.kelola_atas_nama';
    case Teams = 'tim.kelola';
    case OpdAccounts = 'akun_opd.kelola';
    case Announcements = 'pemberitahuan.kirim';
    case Branding = 'tampilan.kelola';
    case InternalAccounts = 'akun_internal.kelola';
    case Supervision = 'pengawasan.kelola';
    case Audit = 'audit.lihat';
    case Switches = 'sakelar.kelola';
    case System = 'sistem.konfigurasi';
    case ApiAccess = 'api.kelola';

    /** @return list<self> dimiliki setiap admin website tanpa diwariskan */
    public static function adminDefaults(): array
    {
        return [self::Services, self::TeamTasks, self::Teams, self::OpdAccounts, self::Announcements];
    }

    /** @return list<self> boleh diberikan superadmin ke admin website tertentu */
    public static function inheritable(): array
    {
        return [self::InternalAccounts, self::Supervision, self::Branding, self::Audit, self::ApiAccess];
    }

    /** Kalimat sehari-hari untuk layar pewarisan; kode kewenangan tidak ditampilkan. */
    public function label(): string
    {
        return match ($this) {
            self::Services => 'Menyusun layanan',
            self::TeamTasks => 'Mengubah tugas tim atas nama tim',
            self::Teams => 'Mengelola tim dan sub-tim',
            self::OpdAccounts => 'Mengelola akun OPD',
            self::Announcements => 'Mengirim pemberitahuan ke OPD',
            self::Branding => 'Boleh mengubah identitas portal',
            self::InternalAccounts => 'Boleh mengelola akun pegawai dan pimpinan',
            self::Supervision => 'Boleh mengatur lingkup pengawasan',
            self::Audit => 'Boleh melihat jejak audit',
            self::Switches => 'Mengatur sakelar fitur',
            self::System => 'Mengatur konfigurasi sistem',
            self::ApiAccess => 'Boleh mengelola kunci akses API',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Branding => 'Nama portal, nama instansi, dan logo.',
            self::InternalAccounts => 'Membuat akun internal dan mengatur keanggotaan tim. Tidak termasuk admin website dan superadmin.',
            self::Supervision => 'Menentukan pegawai yang mengawasi tim atau bidang tertentu. Dipakai bersama izin mengelola akun pegawai.',
            self::Audit => 'Riwayat perubahan akun, layanan, dan pengaturan.',
            self::ApiAccess => 'Membuat, membatasi, dan mencabut kunci untuk bot, aplikasi, dan agen AI. Kunci tingkat tinggi bisa membaca isi permohonan.',
            default => '',
        };
    }
}
