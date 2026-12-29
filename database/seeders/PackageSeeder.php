<?php

namespace Database\Seeders;

use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Paket layanan tim beserta item, kartu, dan template dokumen. */
class PackageSeeder extends Seeder
{
    private array $tpl = [];

    public function run(): void
    {
        $this->templates();

        $this->pkg('VER', 'ver-berkas', 'Verifikasi berkas', 'Penerimaan dan verifikasi kelengkapan berkas permohonan.', [], [
            ['Surat permohonan', 'Surat resmi dari Kepala Perangkat Daerah.', 'request', 'submission', [
                $this->upload('surat', 'Surat permohonan bertanda tangan', true, 'surat'),
                $this->note('ringkasan', 'Ringkasan kebutuhan', true),
            ]],
            ['Dokumen persiapan pembangunan aplikasi', 'Dokumen analisis kebutuhan dan perencanaan.', 'request', 'submission', [
                $this->upload('analisis', 'Dokumen analisis kebutuhan', true, 'analisis'),
                $this->upload('perencanaan', 'Dokumen perencanaan', true, 'rencana'),
            ]],
            ['Dokumen serah terima aplikasi', 'Dokumen wajib saat aplikasi selesai dibangun.', 'request', 'submission', [
                $this->text('url', 'Alamat aplikasi (staging)', true),
                $this->upload('manual', 'Manual pengguna', true),
                $this->text('repo', 'Tautan kode sumber', false),
            ]],
        ]);

        $this->pkg('IDS', 'ids-telaah', 'Telaah kebutuhan data', 'Menelaah data yang diminta OPD: pemilik data, mekanisme berbagi (API/berbagi data), dan rekomendasi.', [
            ['Data dari katalog', 'Pilih data/API yang sudah ada di Inventaris SPBE.', 'data_api', [
                ['key' => 'catalog_app_id', 'label' => 'Data/API', 'type' => 'catalog', 'required' => true],
                ['key' => 'keperluan', 'label' => 'Keperluan', 'type' => 'textarea', 'required' => true],
            ]],
            ['Usulan data baru', 'Data yang belum ada di katalog.', null, [
                ['key' => 'nama', 'label' => 'Nama data', 'type' => 'text', 'required' => true],
                ['key' => 'pemilik', 'label' => 'Perkiraan pemilik data', 'type' => 'text', 'required' => false],
                ['key' => 'keperluan', 'label' => 'Keperluan', 'type' => 'textarea', 'required' => true],
            ]],
        ], [
            ['Klarifikasi kebutuhan data', 'Pertanyaan teknis tentang data yang diminta.', 'request', 'manual', [$this->note('jawaban', 'Jawaban', true)]],
            ['Hasil telaah data', 'Rekomendasi Tim Interoperabilitas Data.', 'info', 'complete', []],
        ]);
        $this->pkg('IDS', 'ids-akses', 'Penyediaan akses data', 'Menyiapkan akses ke data yang disetujui.', [], [
            ['Kontak teknis pengembang', null, 'request', 'stage_start', [$this->text('nama', 'Nama dan nomor kontak', true), $this->note('ip', 'Alamat IP server pengakses', false)]],
            ['Akses data siap', null, 'info', 'complete', []],
        ]);
        $this->pkg('IDS', 'ids-integrasi', 'Integrasi sistem', 'Menghubungkan aplikasi dengan sistem lain sesuai data yang disetujui.', [
            ['Integrasi API', null, null, [['key' => 'tujuan', 'label' => 'Sistem tujuan', 'type' => 'text', 'required' => true]]],
        ], [
            ['Spesifikasi integrasi', null, 'request', 'stage_start', [$this->upload('spek', 'Dokumen spesifikasi API', true), $this->note('catatan', 'Catatan', false)]],
            ['Integrasi selesai', null, 'info', 'complete', []],
        ]);

        foreach ([['KIUF-FUNGSI', 'uji-fungsi', 'Uji fungsi'], ['KIUF-INTEGRASI', 'uji-integrasi', 'Uji integrasi'], ['KIUF-BEBAN', 'uji-beban', 'Uji beban'], ['KIUF-KEAMANAN', 'uji-keamanan', 'Uji keamanan']] as [$team, $code, $name]) {
            $comps = [
                $this->text('url', 'Alamat lingkungan uji', true),
                $this->text('akun', 'Akun uji (username)', true),
                $this->upload('skenario', 'Skenario uji', $code === 'uji-fungsi', 'skenario'),
            ];
            if ($code === 'uji-keamanan') {
                $comps[] = ['key' => 'izin', 'type' => 'toggle', 'label' => 'Bersedia dilakukan uji penetrasi', 'required' => true];
            }
            $this->pkg($team, $code, $name, "{$name} aplikasi sebelum beroperasi.", [], [
                ['Akses lingkungan uji', 'Diisi OPD agar tim bisa mulai menguji.', 'request', 'stage_start', $comps],
                ["Hasil {$name}", 'Ringkasan hasil pengujian.', 'info', 'complete', []],
                ['Perbaikan temuan', 'Temuan yang perlu diperbaiki OPD.', 'request', 'manual', [$this->note('tindak', 'Tindak lanjut perbaikan', true), $this->upload('bukti', 'Bukti perbaikan', false)]],
            ]);
        }

        $this->pkg('PSE', 'pse-registrasi', 'Registrasi PSE', 'Pendaftaran sistem elektronik ke Kementerian Komdigi.', [], [
            ['Data PSE', null, 'request', 'stage_start', [
                $this->text('nama', 'Nama sistem elektronik', true),
                ['key' => 'kategori', 'type' => 'choice', 'label' => 'Kategori sistem elektronik', 'required' => true, 'options' => ['Strategis', 'Tinggi', 'Rendah']],
                ['key' => 'go_live', 'type' => 'date', 'label' => 'Rencana tanggal go-live', 'required' => false],
                ['key' => 'pengguna', 'type' => 'number', 'label' => 'Perkiraan jumlah pengguna', 'required' => false, 'min' => 0, 'unit' => 'orang'],
                $this->upload('pernyataan', 'Surat pernyataan', true, 'pse'),
            ]],
            ['Tanda daftar PSE', null, 'info', 'complete', []],
        ]);

        $this->pkg('INFRA-DEP', 'infra-subdomain', 'Pembuatan subdomain', 'Subdomain *.lampungprov.go.id.', [
            ['Subdomain baru', null, null, [
                ['key' => 'subdomain', 'label' => 'Nama subdomain', 'type' => 'text', 'required' => true],
                ['key' => 'ip', 'label' => 'Alamat IP tujuan', 'type' => 'text', 'required' => false],
            ]],
        ], [
            ['Subdomain aktif', null, 'info', 'complete', []],
        ]);
        $this->pkg('INFRA-DEP', 'infra-deploy', 'Deployment dan hosting', 'Penempatan aplikasi di pusat data Diskominfotik.', [], [
            ['Paket rilis aplikasi', null, 'request', 'stage_start', [$this->upload('paket', 'Paket rilis / berkas deployment', false), $this->text('repo', 'Tautan repositori', true)]],
            ['Aplikasi sudah di-deploy', null, 'info', 'complete', []],
        ]);
        $this->pkg('SANDI', 'sandi-insiden', 'Penanganan insiden siber', 'Tanggap insiden: defacement, malware, kebocoran data, DDoS.', [], [
            ['Laporan insiden', null, 'request', 'submission', [
                ['key' => 'jenis', 'type' => 'choice', 'label' => 'Jenis insiden', 'required' => true, 'options' => ['Defacement', 'Malware/ransomware', 'Kebocoran data', 'DDoS', 'Lainnya']],
                $this->note('kronologi', 'Kronologi singkat', true),
                ['key' => 'tanggal', 'type' => 'date', 'label' => 'Tanggal kejadian', 'required' => true],
                ['key' => 'sistem', 'type' => 'multi', 'label' => 'Sistem yang terdampak', 'required' => true, 'options' => ['Portal SPBE', 'Aplikasi OPD', 'Jaringan internal', 'Layanan publik']],
                ['key' => 'jumlah', 'type' => 'number', 'label' => 'Perkiraan sistem terdampak', 'required' => false, 'min' => 1, 'max' => 1000, 'unit' => 'sistem'],
                ['key' => 'laporan_awal', 'type' => 'url', 'label' => 'Tautan laporan awal', 'required' => false, 'hint' => 'Opsional: tautan ke dokumen laporan yang sudah ada.'],
                $this->upload('bukti', 'Bukti tangkapan layar', false),
            ]],
            ['Langkah sementara', 'Instruksi awal dari tim tanggap insiden.', 'info', 'manual', []],
            ['Laporan penanganan insiden', null, 'info', 'complete', []],
        ]);
        $this->pkg('SANDI', 'sandi-tte', 'Sertifikat tanda tangan elektronik (TTE) pejabat', 'Penerbitan sertifikat elektronik BSrE untuk tanda tangan elektronik pejabat, bukan sertifikat SSL situs.', [], [
            ['Data pemohon sertifikat', null, 'request', 'stage_start', [$this->text('nip', 'NIP', true), $this->upload('sk', 'SK jabatan', true)]],
        ]);

        $this->pkg('INFRA-DEP', 'infra-rapat', 'Fasilitas rapat daring', 'Ruang rapat daring (Zoom) untuk kegiatan Perangkat Daerah.', [], [
            ['Tautan rapat siap', 'Tautan dan kode akses rapat daring.', 'info', 'complete', []],
        ]);

        $this->standardFields();
        $this->outputs();
        $this->terpadu();
    }

    /**
     * Contoh tugas tim yang dibagi ke sub-tim (U3): Tim KIUF memegang uji terpadu; bagian uji fungsi dan uji keamanan
     * dipegang sub-timnya, tiap bagian punya hasil kerja sendiri. Tugas selesai otomatis bila kedua bagian selesai.
     */
    private function terpadu(): void
    {
        $this->pkg('KIUF', 'kiuf-uji-terpadu', 'Uji kesesuaian terpadu', 'Uji fungsi dan uji keamanan dikerjakan sub-tim, hasilnya digabung.', [], [
            ['Uji terpadu selesai', 'Hasil uji terpadu tersedia.', 'info', 'complete', []],
        ]);
        Package::where('code', 'kiuf-uji-terpadu')->update([
            'needs' => [['key' => 'tautan_aplikasi', 'label' => 'Tautan aplikasi uji'], ['key' => 'skenario_uji', 'label' => 'Skenario uji']],
            'outputs' => [
                ['key' => 'laporan_fungsi', 'label' => 'Laporan uji fungsi terpadu', 'required' => true, 'official' => true],
                ['key' => 'laporan_keamanan', 'label' => 'Laporan uji keamanan terpadu', 'required' => true, 'official' => true],
                ['key' => 'rekomendasi', 'label' => 'Rekomendasi perbaikan', 'required' => false, 'official' => false],
            ],
            'parts' => [
                ['key' => 'fungsi', 'name' => 'Uji fungsi', 'team_id' => Team::where('code', 'KIUF-FUNGSI')->value('id'), 'outputs' => ['laporan_fungsi']],
                ['key' => 'keamanan', 'name' => 'Uji keamanan', 'team_id' => Team::where('code', 'KIUF-KEAMANAN')->value('id'), 'outputs' => ['laporan_keamanan', 'rekomendasi']],
            ],
        ]);
    }

    /**
     * Keluaran dan masukan paket (serah terima antartim): laporan sub-tim uji ikut hasil resmi sebagai lampiran
     * teknis; registrasi PSE dan deployment membutuhkan laporan uji keamanan.
     */
    private function outputs(): void
    {
        foreach (['uji-fungsi' => 'Laporan hasil uji fungsi', 'uji-integrasi' => 'Laporan hasil uji integrasi', 'uji-beban' => 'Laporan hasil uji beban',
            'uji-keamanan' => 'Laporan teknis uji keamanan'] as $code => $label) {
            Package::where('code', $code)->update(['outputs' => [['key' => 'laporan', 'label' => $label, 'required' => $code === 'uji-keamanan', 'official' => true]]]);
        }
        Package::where('code', 'pse-registrasi')->update(['outputs' => [['key' => 'tanda_daftar', 'label' => 'Tanda daftar PSE', 'required' => false, 'official' => true]],
            'inputs' => ['uji-keamanan:laporan']]);
        Package::where('code', 'infra-deploy')->update(['inputs' => ['uji-keamanan:laporan']]);
        Package::where('code', 'sandi-tte')->update(['outputs' => [['key' => 'surat_keterangan', 'label' => 'Surat keterangan penerbitan sertifikat', 'required' => false, 'official' => true]]]);
    }

    /**
     * Isian baku pada kartu paket: bila kartu layanan menyediakan isian baku yang sama, kartu paket ini tidak
     * dimunculkan lagi dan tim membaca nilainya dari kartu layanan.
     */
    private function standardFields(): void
    {
        $map = [
            'ver-berkas' => ['surat' => 'surat_permohonan', 'ringkasan' => 'ringkasan_kebutuhan', 'analisis' => 'dokumen_analisis', 'perencanaan' => 'dokumen_perencanaan',
                'url' => 'alamat_staging', 'manual' => 'manual_pengguna', 'repo' => 'kode_sumber'],
            'ids-akses' => ['nama' => 'kontak_teknis', 'ip' => 'ip_server'],
            'uji-fungsi' => ['url' => 'alamat_staging', 'akun' => 'akun_uji', 'skenario' => 'skenario_uji'],
            'uji-integrasi' => ['url' => 'alamat_staging', 'akun' => 'akun_uji', 'skenario' => 'skenario_uji'],
            'uji-beban' => ['url' => 'alamat_staging', 'akun' => 'akun_uji', 'skenario' => 'skenario_uji'],
            'uji-keamanan' => ['url' => 'alamat_staging', 'akun' => 'akun_uji', 'skenario' => 'skenario_uji', 'izin' => 'izin_uji_penetrasi'],
            'pse-registrasi' => ['nama' => 'nama_sistem_elektronik'],
            'infra-deploy' => ['repo' => 'kode_sumber'],
        ];
        foreach ($map as $code => $fields) {
            foreach (Card::whereHas('package', fn ($q) => $q->where('code', $code))->get() as $card) {
                $card->update(['components' => array_map(fn ($c) => isset($fields[$c['key']]) ? $c + ['field' => $fields[$c['key']]] : $c, $card->components)]);
            }
        }
    }

    private function templates(): void
    {
        $files = [
            'analisis' => ['VER', 'Template analisis kebutuhan', 'analisis-kebutuhan.docx'],
            'rencana' => ['VER', 'Template perencanaan pembangunan', 'rencana-pembangunan.docx'],
            'surat' => ['VER', 'Template surat permohonan', 'surat-permohonan.docx'],
            'skenario' => ['KIUF-FUNGSI', 'Template skenario uji', 'skenario-uji.xlsx'],
            'pse' => ['PSE', 'Template surat pernyataan PSE', 'surat-pernyataan-pse.docx'],
        ];
        foreach ($files as $k => [$team, $name, $file]) {
            $path = 'template/'.$file;
            Storage::put($path, file_get_contents(__DIR__.'/files/'.$file));
            $this->tpl[$k] = DocumentTemplate::create([
                'team_id' => Team::where('code', $team)->value('id'), 'name' => $name, 'path' => $path, 'original_name' => $file,
            ])->id;
        }
    }

    private function pkg(string $team, string $code, string $name, string $desc, array $items, array $cards): void
    {
        $p = Package::create(['team_id' => Team::where('code', $team)->value('id'), 'code' => $code, 'name' => $name, 'description' => $desc]);
        foreach ($items as $i => [$iname, $idesc, $source, $fields]) {
            PackageItem::create(['package_id' => $p->id, 'name' => $iname, 'description' => $idesc, 'catalog_source' => $source, 'fields' => $fields, 'position' => $i]);
        }
        foreach ($cards as $i => [$title, $cdesc, $kind, $when, $comps]) {
            Card::create(['package_id' => $p->id, 'title' => $title, 'description' => $cdesc, 'kind' => $kind, 'show_when' => $when, 'components' => $comps, 'position' => $i]);
        }
    }

    private function note(string $key, string $label, bool $req): array
    {
        return ['key' => $key, 'type' => 'note', 'label' => $label, 'required' => $req];
    }

    private function text(string $key, string $label, bool $req): array
    {
        return ['key' => $key, 'type' => 'text', 'label' => $label, 'required' => $req];
    }

    private function upload(string $key, string $label, bool $req, ?string $tpl = null): array
    {
        return ['key' => $key, 'type' => 'upload', 'label' => $label, 'required' => $req, 'template_id' => $tpl ? $this->tpl[$tpl] : null];
    }
}
