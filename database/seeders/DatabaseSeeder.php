<?php

namespace Database\Seeders;

use App\Models\CatalogApp;
use App\Models\FeatureSwitch;
use App\Models\Opd;
use App\Models\SupervisionScope;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;

/**
 * Data contoh: tim sesuai Draft SK, akun demo semua peran, paket/kartu, layanan dinas, dan permohonan contoh.
 * Semua kata sandi akun demo: "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $inv = json_decode(file_get_contents(__DIR__.'/data/inventaris.json'), true);
        $short = [
            'Badan Kepegawaian Daerah' => 'BKD', 'Dinas Kesehatan' => 'Dinkes', 'Badan Perencanaan Pembangunan Daerah' => 'Bappeda',
            'Dinas Pendidikan dan Kebudayaan' => 'Disdikbud', 'Badan Pengelola Keuangan dan Aset Daerah' => 'BPKAD',
        ];
        foreach ($inv['opds'] as $name) {
            Opd::create(['name' => $name, 'short' => $short[$name] ?? null]);
        }
        foreach ($inv['applications'] as $a) {
            CatalogApp::create([
                'code' => $a['code'], 'name' => $a['name'] ?: ($a['data_description'] ?: $a['code']), 'opd_name' => $a['opd'],
                'data_description' => $a['data_description'], 'url' => $a['url'], 'status' => $a['status'],
            ]);
        }

        $this->teams();
        $this->users();
        $this->switches();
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

    private function switches(): void
    {
        $rows = [
            // Penyederhanaan 15 Des: fitur berikut dibekukan untuk Rilis 1 (kode tetap ada, nonaktif bawaan).
            ['editor_paket_lama', 'Editor paket lama (Kartu & Item)', 'Menampilkan tab lama Formulir paket dan Item pilihan di editor Tugas tim. Nonaktif: pakai model tunggal Kebutuhan + Hasil kerja.', 'inactive', 'Penyusun alur'],
            ['gabungkan_kartu', 'Gabungkan kartu paket', 'Tombol di penyusun untuk menyusun satu kartu layanan dari beberapa kartu paket yang mirip.', 'inactive', 'Penyusun alur'],
            ['penerima_isian', 'Penerima per isian kartu layanan', 'Admin website memilih tim penerima tiap isian kartu layanan. Nonaktif: isian kartu layanan terbaca semua tim di alur.', 'inactive', 'Penyusun alur'],
            ['opsional_ikut_isian', 'Tahap opsional mengikuti isian OPD', 'Pilihan awal tahap opsional mengikuti jawaban ya/tidak OPD. Nonaktif: Tim Verifikasi memilih sendiri.', 'inactive', 'Penyusun alur'],
            ['pengingat_titik_tunggu', 'Pengingat titik tunggu', 'Pengingat ke OPD selama masa jeda dan pemberitahuan ke Tim Verifikasi setelah batas waktu (php artisan portal:pengingat).', 'inactive', 'Notifikasi'],
            ['aksi_inventaris', 'Perbarui Inventaris SPBE otomatis', 'Status aplikasi di inventaris berubah saat fase selesai (mis. Pengembangan, Aktif). Aktifkan setelah data Inventaris tersambung.', 'inactive', 'Aksi otomatis'],
            ['pendaftaran_mandiri', 'Pendaftaran mandiri akun OPD', 'Pengguna OPD bisa mendaftar sendiri dari halaman depan. Butuh konfigurasi email. Mematikannya hanya menutup pendaftar baru.', 'inactive', 'Akun'],
            ['persetujuan_kepala_opd', 'Persetujuan Kepala OPD', 'Pengajuan harus disetujui atasan OPD sebelum masuk ke Tim Verifikasi.', 'inactive', 'Akun'],
            ['satu_opd_satu_akun', 'Satu OPD satu akun', 'Membatasi satu operator aktif per OPD.', 'inactive', 'Akun'],
            ['notif_wa_email', 'Notifikasi WhatsApp/email', 'Notifikasi juga dikirim lewat WhatsApp atau email.', 'inactive', 'Notifikasi'],
            ['sla', 'Batas waktu (SLA)', 'Batas waktu per tahap dan penanda lama tidak bergerak. Menunggu dasar regulasi.', 'inactive', 'Pemantauan'],
            ['tte', 'Tanda tangan elektronik', 'Hasil resmi ditandatangani lewat TTE (Tim Persandian/BSrE).', 'inactive', 'Hasil'],
            ['api_mobile', 'API aplikasi mobile', 'Membuka rute /api/v1 dengan token untuk aplikasi mobile. Logika sama dengan web.', 'inactive', 'Integrasi'],
            ['template_terisi', 'Template terisi otomatis', 'Template dokumen terisi data permohonan (nama OPD, nomor tiket).', 'idea', 'Bank ide'],
            ['asisten_ai_opd', 'Asisten AI untuk OPD', 'Membantu memilih layanan, mengisi kartu, dan menjelaskan status.', 'idea', 'Bank ide'],
            ['asisten_ai_admin', 'Asisten AI untuk admin', 'Membantu menyusun alur dari SOP, menyusun paket dan kartu, merangkum permohonan.', 'idea', 'Bank ide'],
            ['kartu_bersyarat', 'Kartu bersyarat', 'Pilihan OPD bisa memunculkan tahap tim lain.', 'idea', 'Bank ide'],
        ];
        $rows = array_merge($rows, ModuleRegistry::switches());
        foreach ($rows as [$key, $label, $desc, $status, $group]) {
            FeatureSwitch::create(compact('key', 'label', 'status', 'group') + ['description' => $desc]);
        }
    }
}
