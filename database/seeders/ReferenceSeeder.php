<?php

namespace Database\Seeders;

use App\Models\CatalogApp;
use App\Models\FeatureSwitch;
use App\Models\Opd;
use App\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;

/** Data acuan yang dibutuhkan setiap portal, termasuk portal asli: daftar OPD, inventaris aplikasi, dan sakelar fitur. Tanpa akun dan data contoh. */
class ReferenceSeeder extends Seeder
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
        $this->switches();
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
