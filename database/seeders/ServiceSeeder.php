<?php

namespace Database\Seeders;

use App\Models\DocumentTemplate;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceVersion;
use App\Workflow\PackageSet;
use Illuminate\Database\Seeder;

/** Layanan dinas contoh. "Pengembangan aplikasi" diambil dari draf alur Diskominfotik (3 fase). */
class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $items = fn (string $pkg) => PackageItem::whereHas('package', fn ($q) => $q->where('code', $pkg))->orderBy('position')->pluck('id')->all();
        $surat = $this->suratCard();

        $this->service('APP', 'Pengembangan aplikasi', 'Aplikasi', 'app-window',
            'Pertimbangan teknis sebelum membangun aplikasi, pengujian saat serah terima, sampai aplikasi beroperasi resmi dan tercatat di Inventaris SPBE.',
            [
                'verification_mode' => 'manual',
                'phases' => [
                    [
                        'key' => 'f1', 'name' => 'Pertimbangan teknis', 'opened_by' => 'submission',
                        'service_cards' => [$this->suratCard(['IDS'], true), $this->persiapanCard()],
                        'items' => $items('ids-telaah'),
                        'result_label' => 'Surat pertimbangan teknis',
                        'on_complete' => ['inventory_status' => 'Pengembangan'],
                        'stages' => [
                            ['key' => 'telaah_data', 'team' => 'IDS', 'package' => 'ids-telaah', 'name' => 'Telaah kebutuhan data', 'after' => ['@start']],
                        ],
                        'gap_stages' => [
                            ['key' => 'akses_data', 'team' => 'IDS', 'package' => 'ids-akses', 'name' => 'Penyediaan akses data', 'optional' => true, 'optional_hint' => 'Berjalan bila ada data yang disetujui.'],
                        ],
                    ],
                    [
                        'key' => 'f2', 'name' => 'Serah terima dan pengujian', 'opened_by' => 'opd',
                        'opening_card' => ['title' => 'Ajukan serah terima', 'description' => 'Kirim setelah aplikasi selesai dibangun dan dokumen wajib siap.'],
                        'service_cards' => [$this->serahTerimaCard()],
                        'items' => $items('ids-integrasi'),
                        'result_label' => 'Berita acara hasil uji',
                        'stages' => [
                            ['key' => 'uji_fungsi', 'team' => 'KIUF-FUNGSI', 'package' => 'uji-fungsi', 'name' => 'Uji fungsi'],
                            ['key' => 'uji_integrasi', 'team' => 'KIUF-INTEGRASI', 'package' => 'uji-integrasi', 'name' => 'Uji integrasi'],
                            ['key' => 'uji_beban', 'team' => 'KIUF-BEBAN', 'package' => 'uji-beban', 'name' => 'Uji beban'],
                            ['key' => 'uji_keamanan', 'team' => 'KIUF-KEAMANAN', 'package' => 'uji-keamanan', 'name' => 'Uji keamanan'],
                        ],
                    ],
                    [
                        'key' => 'f3', 'name' => 'Go-live', 'opened_by' => 'auto',
                        'result_label' => 'Surat keterangan aplikasi beroperasi',
                        'on_complete' => ['inventory_status' => 'Aktif'],
                        'stages' => [
                            ['key' => 'registrasi_pse', 'team' => 'PSE', 'package' => 'pse-registrasi', 'name' => 'Registrasi PSE'],
                            ['key' => 'deployment', 'team' => 'INFRA-DEP', 'package' => 'infra-deploy', 'name' => 'Deployment', 'optional' => true, 'optional_hint' => 'Bila aplikasi di-hosting di pusat data Diskominfotik.',
                                'optional_field' => 'serah_terima.hosting'],
                            ['key' => 'integrasi', 'team' => 'IDS', 'package' => 'ids-integrasi', 'name' => 'Integrasi sistem', 'optional' => true, 'optional_hint' => 'Bila aplikasi perlu terhubung dengan sistem lain.', 'after' => ['registrasi_pse']],
                        ],
                    ],
                ],
            ]);

        $this->service('SUB', 'Permohonan subdomain', 'Infrastruktur', 'globe',
            'Pembuatan subdomain *.lampungprov.go.id untuk aplikasi atau website Perangkat Daerah.',
            ['verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Pembuatan subdomain', 'opened_by' => 'submission', 'service_cards' => [$surat],
                'items' => $items('infra-subdomain'), 'result_label' => 'Konfirmasi subdomain aktif',
                'stages' => [['key' => 'dns', 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain', 'name' => 'Konfigurasi DNS']],
            ]]]);

        $this->service('INS', 'Penanganan insiden siber', 'Keamanan', 'shield-alert',
            'Layanan darurat. Berkas diloloskan otomatis agar Tim Persandian bisa langsung bertindak.',
            ['verification_mode' => 'auto', 'phases' => [[
                'key' => 'f1', 'name' => 'Tanggap insiden', 'opened_by' => 'submission',
                'result_label' => 'Laporan penanganan insiden',
                'stages' => [['key' => 'tanggap', 'team' => 'SANDI', 'package' => 'sandi-insiden', 'name' => 'Tanggap insiden', 'after' => ['@start']]],
            ]]]);

        $this->service('PSE', 'Pendaftaran PSE', 'Tata kelola', 'badge-check',
            'Pendaftaran sistem elektronik milik Perangkat Daerah sebagai Penyelenggara Sistem Elektronik.',
            ['verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Pendaftaran', 'opened_by' => 'submission', 'service_cards' => [$surat],
                'result_label' => 'Tanda daftar PSE',
                'stages' => [['key' => 'registrasi_pse', 'team' => 'PSE', 'package' => 'pse-registrasi', 'name' => 'Registrasi PSE']],
            ]]]);

        // Contoh penutupan oleh tim (Fitur baris 46): tanpa dokumen resmi, tim mengirim tautan rapat lalu fase selesai.
        $this->service('RPT', 'Fasilitas rapat daring', 'Dukungan teknis', 'video',
            'Penyediaan ruang rapat daring untuk kegiatan Perangkat Daerah. Tautan dikirim langsung oleh tim.',
            // Bukan layanan darurat: verifikasi dilewati karena kartu layanannya tidak punya isian bertanda periksa (UB-3).
            ['verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Penyediaan rapat', 'opened_by' => 'submission', 'closing' => 'team', 'items' => [],
                'result_label' => 'Tautan rapat daring',
                'service_cards' => [['key' => 'rapat', 'title' => 'Rincian rapat', 'description' => 'Isi jadwal dan perkiraan peserta.', 'components' => [
                    ['key' => 'judul', 'type' => 'text', 'label' => 'Nama kegiatan', 'required' => true, 'as_title' => true, 'recipients' => ['INFRA-DEP']],
                    ['key' => 'tanggal', 'type' => 'date', 'label' => 'Tanggal', 'required' => true, 'recipients' => ['INFRA-DEP']],
                    ['key' => 'jam', 'type' => 'text', 'label' => 'Jam mulai dan selesai', 'required' => true, 'recipients' => ['INFRA-DEP'], 'hint' => 'Contoh: 09.00–11.00 WIB'],
                    ['key' => 'peserta', 'type' => 'number', 'label' => 'Perkiraan peserta', 'required' => true, 'min' => 1, 'max' => 1000, 'unit' => 'orang', 'recipients' => ['INFRA-DEP']],
                    // Tabel isian berulang (F-5) dan isian bersyarat (F-7).
                    ['key' => 'narasumber', 'type' => 'table', 'label' => 'Narasumber yang perlu hak tuan rumah', 'required' => false, 'max_rows' => 10, 'recipients' => ['INFRA-DEP'],
                        'columns' => [['key' => 'nama', 'label' => 'Nama', 'type' => 'text'], ['key' => 'email', 'label' => 'Email', 'type' => 'text']]],
                    ['key' => 'rekam', 'type' => 'toggle', 'label' => 'Rapat perlu direkam', 'required' => true, 'recipients' => ['INFRA-DEP']],
                    ['key' => 'email_rekaman', 'type' => 'email', 'label' => 'Email penerima rekaman', 'required' => true, 'recipients' => ['INFRA-DEP'],
                        'show_if' => ['key' => 'rekam', 'value' => true]],
                ]]],
                'stages' => [['key' => 'siapkan', 'team' => 'INFRA-DEP', 'package' => 'infra-rapat', 'name' => 'Siapkan ruang rapat', 'after' => ['ver']]],
            ]]]);

        // Contoh tugas tim yang dibagi ke sub-tim (U3): satu langkah, dua bagian (uji fungsi, uji keamanan).
        $this->service('UKT', 'Uji kesesuaian terpadu', 'Aplikasi', 'flask-conical',
            'Pengujian fungsi dan keamanan dalam satu permohonan; sub-tim uji mengerjakan bagiannya masing-masing.',
            ['verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Pengujian terpadu', 'opened_by' => 'submission', 'service_cards' => [$surat],
                'items' => [], 'result_label' => 'Berita acara uji terpadu',
                'stages' => [['key' => 'uji_terpadu', 'team' => 'KIUF', 'package' => 'kiuf-uji-terpadu', 'name' => 'Uji terpadu']],
            ]]]);

        $this->service('UJI', 'Uji kelaikan aplikasi', 'Aplikasi', 'flask-conical',
            'Pengujian fungsi, integrasi, beban, dan keamanan untuk aplikasi yang sudah berjalan.',
            ['verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Pengujian', 'opened_by' => 'submission', 'service_cards' => [$surat],
                'result_label' => 'Berita acara hasil uji',
                'stages' => [
                    ['key' => 'uji_fungsi', 'team' => 'KIUF-FUNGSI', 'package' => 'uji-fungsi', 'name' => 'Uji fungsi'],
                    ['key' => 'uji_keamanan', 'team' => 'KIUF-KEAMANAN', 'package' => 'uji-keamanan', 'name' => 'Uji keamanan'],
                    ['key' => 'telaah_data', 'team' => 'IDS', 'package' => 'ids-telaah', 'name' => 'Telaah data', 'optional' => true, 'optional_hint' => 'Bila aplikasi memakai data lintas OPD.'],
                ],
            ]]], publish: false);
    }

    /** Kartu layanan "Surat permohonan" (isian baku sama dengan kartu Tim Verifikasi sehingga kartu itu tidak muncul ganda). */
    private function suratCard(array $ringkasanTo = [], bool $withApp = false): array
    {
        $comps = [
            ['key' => 'surat', 'type' => 'upload', 'label' => 'Surat permohonan bertanda tangan', 'required' => true, 'field' => 'surat_permohonan',
                'template_id' => $this->template('surat-permohonan.docx'), 'accept' => ['PDF'], 'max_kb' => 5120,
                'verify' => true, 'verify_hint' => 'Ditandatangani Kepala Perangkat Daerah, perihal sesuai layanan yang diajukan.'],
        ];
        if ($withApp) {
            $comps[] = ['key' => 'nama_aplikasi', 'type' => 'text', 'label' => 'Nama aplikasi', 'required' => true, 'field' => 'nama_aplikasi', 'recipients' => $ringkasanTo];
        }
        $comps[] = ['key' => 'ringkasan', 'type' => 'note', 'label' => 'Ringkasan kebutuhan', 'required' => true, 'field' => 'ringkasan_kebutuhan',
            'recipients' => $ringkasanTo, 'hint' => 'Tuliskan tujuan dan pengguna layanan secara singkat.'];
        $comps[] = ['key' => 'kontak', 'type' => 'text', 'label' => 'Narahubung', 'required' => false, 'prefill' => 'user_name', 'hint' => 'Nama dan nomor yang bisa dihubungi tim.'];

        return ['key' => 'surat', 'title' => 'Surat permohonan', 'description' => 'Surat resmi dari Kepala Perangkat Daerah beserta ringkasan kebutuhan.', 'components' => $comps];
    }

    private function persiapanCard(): array
    {
        return ['key' => 'persiapan', 'title' => 'Dokumen persiapan pembangunan aplikasi', 'description' => 'Dokumen analisis kebutuhan dan perencanaan.', 'components' => [
            ['key' => 'info', 'type' => 'info', 'label' => 'Gunakan template yang tersedia. Dokumen diperiksa kesesuaiannya dengan Arsitektur SPBE dan Peta Rencana SPBE.'],
            ['key' => 'analisis', 'type' => 'upload', 'label' => 'Dokumen analisis kebutuhan', 'required' => true, 'field' => 'dokumen_analisis', 'accept' => ['PDF', 'Dokumen Word'],
                'template_id' => $this->template('analisis-kebutuhan.docx'), 'verify' => true, 'verify_hint' => 'Cek potensi duplikasi dengan aplikasi sejenis di Inventaris SPBE.'],
            ['key' => 'perencanaan', 'type' => 'upload', 'label' => 'Dokumen perencanaan', 'required' => true, 'field' => 'dokumen_perencanaan', 'accept' => ['PDF', 'Dokumen Word'],
                'template_id' => $this->template('rencana-pembangunan.docx'), 'verify' => true],
        ]];
    }

    /** Satu kartu serah terima menggantikan empat kartu "Akses lingkungan uji" milik sub-tim uji (temuan S-6). */
    private function serahTerimaCard(): array
    {
        $uji = ['KIUF-FUNGSI', 'KIUF-INTEGRASI', 'KIUF-BEBAN', 'KIUF-KEAMANAN'];

        return ['key' => 'serah_terima', 'title' => 'Dokumen serah terima aplikasi', 'description' => 'Diisi saat aplikasi selesai dibangun. Isian dibagikan ke sub-tim uji yang membutuhkannya.', 'components' => [
            ['key' => 'h_aplikasi', 'type' => 'heading', 'label' => 'Aplikasi'],
            ['key' => 'url', 'type' => 'url', 'label' => 'Alamat aplikasi (staging)', 'required' => true, 'field' => 'alamat_staging', 'recipients' => $uji, 'verify' => true, 'verify_hint' => 'Alamat bisa dibuka.'],
            ['key' => 'manual', 'type' => 'upload', 'label' => 'Manual pengguna', 'required' => true, 'field' => 'manual_pengguna', 'recipients' => ['KIUF-FUNGSI'], 'verify' => true, 'accept' => ['PDF']],
            ['key' => 'repo', 'type' => 'url', 'label' => 'Tautan kode sumber', 'required' => true, 'field' => 'kode_sumber', 'recipients' => ['KIUF-KEAMANAN', 'INFRA-DEP']],
            ['key' => 'h_akses', 'type' => 'heading', 'label' => 'Akses pengujian'],
            ['key' => 'akun', 'type' => 'text', 'label' => 'Akun uji (username)', 'required' => true, 'field' => 'akun_uji', 'recipients' => $uji],
            ['key' => 'sandi', 'type' => 'text', 'label' => 'Kata sandi akun uji', 'required' => true, 'field' => 'kata_sandi_uji', 'recipients' => $uji, 'secret' => true,
                'hint' => 'Hanya terbaca sub-tim uji dan disembunyikan setelah pengujian selesai. Ganti kata sandi setelah pengujian.'],
            ['key' => 'skenario', 'type' => 'upload', 'label' => 'Skenario uji', 'required' => true, 'field' => 'skenario_uji', 'recipients' => ['KIUF-FUNGSI', 'KIUF-INTEGRASI', 'KIUF-BEBAN'],
                'template_id' => $this->template('skenario-uji.xlsx'), 'accept' => ['Lembar kerja', 'PDF']],
            ['key' => 'izin', 'type' => 'toggle', 'label' => 'Bersedia dilakukan uji penetrasi', 'required' => true, 'field' => 'izin_uji_penetrasi', 'recipients' => ['KIUF-KEAMANAN']],
            ['key' => 'hosting', 'type' => 'toggle', 'label' => 'Aplikasi di-hosting di pusat data Diskominfotik', 'required' => true, 'recipients' => ['INFRA-DEP'],
                'hint' => 'Menentukan apakah tahap Deployment dijalankan.'],
        ]];
    }

    private function template(string $file): ?int
    {
        return DocumentTemplate::where('original_name', $file)->value('id');
    }

    private function service(string $code, string $name, string $category, string $icon, string $desc, array $definition, bool $publish = true, ?string $estimate = null): void
    {
        $estimates = ['APP' => '± 5–10 hari kerja', 'SUB' => '± 2 hari kerja', 'DATA' => '± 3 hari kerja', 'INS' => 'Respon < 24 jam', 'UKT' => '± 5 hari kerja'];
        $s = Service::create([
            'code' => $code, 'name' => $name, 'category' => $category, 'icon' => $icon,
            'description' => $desc, 'estimate_label' => $estimate ?? ($estimates[$code] ?? null), 'is_active' => $publish,
            'allow_letter' => $code === 'SUB', // contoh layanan yang membuka jalur surat resmi (docs/20)
            'require_items' => $code === 'SUB', // nama subdomain ditulis di kebutuhan
        ]);
        $v = ServiceVersion::create([
            'service_id' => $s->id, 'number' => 1, 'status' => $publish ? 'published' : 'draft',
            'definition' => $definition, 'published_at' => $publish ? now() : null,
            'package_snapshot' => $publish ? PackageSet::take($definition) : null,
        ]);
        if ($publish) {
            $s->update(['active_version_id' => $v->id]);
        }
    }
}
