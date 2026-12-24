<?php

namespace Database\Seeders;

use App\Models\Opd;
use App\Models\SupervisionScope;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh: tim sesuai Draft SK, akun demo semua peran, paket/kartu, layanan dinas, dan permohonan contoh.
 * Semua kata sandi akun demo: "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceSeeder::class);
        $this->teams();
        $this->users();
        $this->call([PackageSeeder::class, ServiceSeeder::class, DemoRequestSeeder::class]);
    }

    private function teams(): void
    {
        $mk = fn ($code, $name, $kind = 'layanan', $color = 'sky', $parent = null, $desc = null, $bidang = null) => Team::create([
            'code' => $code, 'name' => $name, 'kind' => $kind, 'color' => $color,
            'bidang' => $parent ? null : $bidang,
            'parent_id' => $parent ? Team::where('code', $parent)->value('id') : null, 'description' => $desc,
        ]);
        $mk('VER', 'Tim Penerima dan Verifikasi Berkas', 'verifikasi', 'violet', null, 'Pintu depan: menerima, memverifikasi, mengklasifikasi, dan mengonsolidasi hasil.', 'SPBE');
        $mk('KIUF', 'Tim Keamanan Informasi dan Pengujian Kesesuaian Fungsi', 'layanan', 'amber', null, 'Pengujian aplikasi sebelum beroperasi.', 'TIK');
        $mk('KIUF-FUNGSI', 'Sub Tim Uji Fungsi', 'layanan', 'amber', 'KIUF');
        $mk('KIUF-INTEGRASI', 'Sub Tim Uji Integrasi', 'layanan', 'amber', 'KIUF');
        $mk('KIUF-BEBAN', 'Sub Tim Uji Beban', 'layanan', 'amber', 'KIUF');
        $mk('KIUF-KEAMANAN', 'Sub Tim Uji Keamanan', 'layanan', 'amber', 'KIUF');
        $mk('PSE', 'Tim Pendaftaran Penyelenggara Sistem Elektronik', 'layanan', 'emerald', null, 'Pendaftaran PSE lingkup privat/publik.', 'SPBE');
        $mk('IDS', 'Tim Interoperabilitas Data dan Statistik', 'layanan', 'sky', null, 'Telaah kebutuhan data, akses data, dan integrasi.', 'Statistik');
        $mk('INFRA', 'Tim Infrastruktur, Jaringan dan Dukungan Teknis TIK', 'layanan', 'teal', null, null, 'TIK');
        $mk('INFRA-DEP', 'Sub Tim Infrastruktur dan Deployment', 'layanan', 'teal', 'INFRA');
        $mk('INFRA-OPS', 'Sub Tim Operasional dan Keamanan', 'layanan', 'teal', 'INFRA');
        $mk('INFRA-DUK', 'Sub Tim Dukungan Teknis dan Layanan OPD', 'layanan', 'teal', 'INFRA');
        $mk('SANDI', 'Tim Persandian dan Tanggap Insiden Siber', 'layanan', 'rose', null, 'Tanggap insiden siber dan sertifikat elektronik.', 'Persandian');
    }

    private function users(): void
    {
        $team = fn ($code) => Team::where('code', $code)->value('id');
        $opd = fn ($name) => Opd::where('name', $name)->value('id');
        // Akun pribadi; pekerjaan pegawai dinas ditentukan keanggotaan timnya [kode tim, anggota|koordinator].
        $rows = [
            ['superadmin@spbe.test', 'Rina Superadmin', 'superadmin', [], null, 'Superadmin sistem'],
            ['pimpinan@spbe.test', 'Drs. Hendra Wijaya', 'pimpinan', [], null, 'Kepala Diskominfotik (Pengarah)'],
            ['ketua@spbe.test', 'Ir. Sari Puspita', 'pimpinan', [], null, 'Ketua Tim Integrasi'],
            ['kabid.tik@spbe.test', 'Ir. Darmawan Putra', 'pegawai', [['KIUF', 'koordinator']], null, 'Kepala Bidang TIK'],
            ['kabid.spbe@spbe.test', 'Dra. Ratna Kusuma', 'pegawai', [['PSE', 'koordinator']], null, 'Kepala Bidang Tata Kelola SPBE'],
            ['koordinator.kiuf@spbe.test', 'Bambang Saputra', 'pegawai', [['KIUF', 'koordinator']], null, 'Koordinator Tim KIUF'],
            ['adminweb@spbe.test', 'Dewi Lestari', 'admin_web', [], null, 'Bidang Tata Kelola SPBE'],
            ['verifikasi@spbe.test', 'Andi Pratama', 'pegawai', [['VER', 'anggota']], null, 'Analis Tata Kelola SPBE'],
            ['verifikasi2@spbe.test', 'Maya Anggraini', 'pegawai', [['VER', 'anggota']], null, 'Pranata Komputer'],
            ['ids@spbe.test', 'Fajar Nugroho', 'pegawai', [['IDS', 'anggota']], null, 'Statistisi'],
            ['uji.fungsi@spbe.test', 'Lina Marlina', 'pegawai', [['KIUF-FUNGSI', 'anggota']], null, 'Pranata Komputer'],
            ['uji.integrasi@spbe.test', 'Rudi Hartono', 'pegawai', [['KIUF-INTEGRASI', 'anggota']], null, 'Pranata Komputer'],
            ['uji.beban@spbe.test', 'Tono Wibowo', 'pegawai', [['KIUF-BEBAN', 'anggota']], null, 'Pranata Komputer'],
            ['uji.keamanan@spbe.test', 'Yusuf Habibi', 'pegawai', [['KIUF-KEAMANAN', 'anggota']], null, 'Sandiman'],
            ['uji.keamanan2@spbe.test', 'Rahmat Hidayat', 'pegawai', [['KIUF-KEAMANAN', 'anggota']], null, 'Sandiman'],
            ['pse@spbe.test', 'Nadia Putri', 'pegawai', [['PSE', 'anggota']], null, 'Analis Kebijakan'],
            ['infra@spbe.test', 'Agus Setiawan', 'pegawai', [['INFRA-DEP', 'anggota']], null, 'Pranata Komputer'],
            // Satu orang dua posisi (seperti di draf SK): koordinator Tim Infrastruktur sekaligus anggota Sub Tim Uji Beban.
            ['koordinator.infra@spbe.test', 'Hendro Kusuma', 'pegawai', [['INFRA', 'koordinator'], ['KIUF-BEBAN', 'anggota']], null, 'Pranata Komputer Ahli Madya'],
            ['sandi@spbe.test', 'Eko Prasetyo', 'pegawai', [['SANDI', 'anggota']], null, 'Sandiman'],
            ['opd.bkd@spbe.test', 'Siti Rahmawati', 'opd', [], $opd('Badan Kepegawaian Daerah'), 'Operator OPD'],
            ['opd.dinkes@spbe.test', 'dr. Arif Gunawan', 'opd', [], $opd('Dinas Kesehatan'), 'Operator OPD'],
            ['opd.bappeda@spbe.test', 'Wulan Sari', 'opd', [], $opd('Badan Perencanaan Pembangunan Daerah'), 'Operator OPD'],
            // docs/18: rekan satu OPD yang belum terverifikasi; hanya melihat permohonannya sendiri.
            ['opd.dinkes2@spbe.test', 'Nurul Aini', 'opd', [], $opd('Dinas Kesehatan'), 'Staf Data'],
        ];
        foreach ($rows as [$email, $name, $role, $memberships, $opdId, $title]) {
            $u = User::create(['email' => $email, 'name' => $name, 'role' => $role, 'opd_id' => $opdId, 'title' => $title, 'password' => 'password', 'email_verified_at' => now(),
                ...($role === 'opd' && $email !== 'opd.dinkes2@spbe.test' ? ['is_opd_admin' => true, 'verified_at' => now(), 'verified_via' => 'admin'] : [])]);
            foreach ($memberships as [$code, $as]) {
                TeamMembership::create(['user_id' => $u->id, 'team_id' => $team($code), 'role' => $as]);
            }
        }
        // Lingkup pengawasan contoh (docs/13): Kabid TIK mengawasi bidang TIK; Kabid SPBE mengawasi semua tim.
        SupervisionScope::create(['user_id' => User::where('email', 'kabid.tik@spbe.test')->value('id'), 'bidang' => 'TIK']);
        SupervisionScope::create(['user_id' => User::where('email', 'kabid.spbe@spbe.test')->value('id'), 'all_teams' => true]);
    }
}
