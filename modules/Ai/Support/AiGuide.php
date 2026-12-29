<?php

namespace Modules\Ai\Support;

use App\Support\Branding;

use App\Models\Service;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Workflow\ComponentRules;

/**
 * Panduan AI untuk menyusun alur layanan dinas, dibangkitkan dari data terkini (pengganti docs/03 yang statis).
 * Admin website mengunduhnya, menempelkannya ke AI mana pun, lalu mengimpor JSON hasilnya ke draf.
 *
 * Panduan ini sengaja HANYA berisi struktur: nama tim, kode, paket, dan judul kartu. Tidak ada data permohonan,
 * nama orang, atau isi dokumen, karena berkasnya boleh dibawa ke penyedia AI luar.
 */
class AiGuide
{
    public static function markdown(?Service $service = null, ?ServiceVersion $version = null): string
    {
        $teams = Team::with(['packages' => fn ($q) => $q->where('is_active', true)->orderBy('name'), 'packages.cards', 'packages.items', 'parent'])
            ->withCount('workers')->where('kind', 'layanan')->orderBy('parent_id')->orderBy('code')->get()
            ->filter(fn ($t) => $t->packages->isNotEmpty());
        $example = self::example($teams);
        $portal = Branding::data();
        $now = now()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i');
        $lines = [];
        $w = function (string ...$l) use (&$lines) { array_push($lines, ...$l); };

        $w("# Panduan AI: merancang alur layanan dinas — {$portal['name']}", '',
            "Dibuat otomatis dari portal pada {$now} WIB. Daftar tim, tugas tim, kebutuhan, dan hasil kerja di bawah adalah data terkini.", '',
            'Cara pakai: salin seluruh berkas ini ke AI (ChatGPT, Claude, Gemini, dll.), lalu ceritakan SOP layanan yang ingin disusun.',
            'Keluaran AI berupa berkas JSON. Impor di **Penyusun layanan → buka draf → Impor**; definisi masuk ke draf, periksa daftar masalah sebelum terbit.', '',
            '> Jangan tempelkan data permohonan, nama orang, isi dokumen OPD, atau kata sandi ke AI. Cukup SOP dan nama layanan.', '',
            '---', '',
            '## Peran Anda (AI)', '',
            "Anda membantu {$portal['institution']} menyusun **alur layanan dinas** dari SOP. Tanyakan hal yang belum jelas,",
            'lalu hasilkan satu blok JSON sesuai format di bawah. Jangan mengarang tim atau tugas tim di luar daftar; bila tidak ada yang cocok,',
            'tulis di catatan bahwa tim/tugas tim itu perlu dibuat dulu oleh tim yang bersangkutan.', '',
            '## Aturan alur (model baru: tugas tim, kebutuhan, hasil kerja, kotak OPD)', '',
            '1. Alur disusun dari **kotak OPD** ("OPD mengajukan" di awal, "OPD menerima hasil" di akhir, dan kotak OPD di tengah bila ada jeda) dan **langkah tim**. Di JSON mesin, tiap batas kotak OPD disimpan sebagai blok `phases` (`"submission"` untuk pengajuan awal, `"opd"` untuk kotak OPD di tengah dengan `opening_card`, atau `"auto"` bila langsung lanjut).',
            '2. **Tim Verifikasi** wajib di awal (memeriksa berkas) dan di akhir (menyusun **hasil akhir**, `result_label`). Keduanya ditambahkan otomatis; jangan ditulis sebagai langkah dan jangan memakai `"closing": "team"`.',
            '3. Setiap **langkah** dikerjakan satu tim/sub-tim memakai satu **tugas tim** (`package`) milik tim itu beserta **kebutuhan** dan **hasil kerja** (`outputs`) yang didefinisikan tim.',
            '4. `after` menentukan urutan langkah: `["ver"]` setelah verifikasi (bawaan), `["@start"]` bersamaan dengan verifikasi, atau daftar kunci langkah lain yang harus selesai dulu.',
            '5. Tidak boleh ada garis melingkar. Pengembalian, perbaikan, dan pembatalan sudah ditangani sistem; jangan digambar.',
            '6. Jangan memakai langkah opsional (`optional`). Semua langkah dijalankan. Bila ada pekerjaan yang hanya kadang diperlukan, tulis di catatan supaya admin memutuskan, misalnya dengan layanan terpisah.',
            '7. `gap_stages` = langkah yang berjalan setelah satu bagian selesai, selama OPD menyiapkan bagian berikutnya.',
            '8. Layanan darurat (tanpa menunggu verifikasi manual): `"verification_mode": "auto"`.',
            '9. Kunci (`key`) huruf kecil, angka, garis bawah; unik di seluruh layanan.',
            '10. `on_complete.inventory_status` (opsional) mengubah status aplikasi di Inventaris SPBE saat bagian selesai. Nilai yang boleh: '.implode(', ', array_map(fn ($s) => "`{$s}`", config('workflow.inventory_statuses'))).'.', '',
            '11. **Formulir kotak OPD** (`service_cards`) berisi isian kebutuhan yang ditanyakan ke OPD saat pengajuan atau saat OPD membuka kelanjutan. Urutan pertama biasanya surat permohonan. Bagian `"auto"` tidak boleh punya formulir OPD.',
            '12. Setiap isian formulir: `key`, `type` ('.implode(', ', array_map(fn ($t) => "`{$t}`", [...ComponentRules::INPUT_TYPES, ...ComponentRules::DISPLAY_TYPES])).'), `label`, `required`. Pilihan (`choice`/`multi`) wajib punya `options`. `heading` dan `info` hanya tampilan.',
            '13. Data mengikuti garis. `verify: true` + `verify_hint` = diperiksa Tim Verifikasi. Isian kata sandi wajib `secret: true` (jenis `text`) dengan `recipients` berisi kode tim pembaca.',
            '14. `field` = data/informasi baku (daftar di bawah). Formulir tugas tim yang semua isian wajibnya sudah dijawab di formulir kotak OPD tidak ditanyakan dua kali.',
            '15. `items` = nomor pilihan katalog yang ditawarkan ke OPD pada bagian itu.',
            '16. Tandai `verify: true` pada setiap isian yang harus diperiksa Tim Verifikasi, minimal satu, misalnya surat permohonan.',
            '17. Satu isian `text` yang wajib, tidak rahasia, dan tanpa `show_if` di formulir pengajuan boleh diberi `"as_title": true`; jawabannya menjadi judul permohonan. Kotak OPD di tengah boleh punya `"wait": {"remind_days": 14, "deadline_days": 90}`.',
            '18. Jenis `table` = tabel isian berulang (`columns`: `key`, `label`, `type` text/number/date; `max_rows`). `show_if: {"key": "isianLain", "value": true}` = isian tampil hanya bila isian lain bernilai itu.', '',
            '## Data dan informasi baku (`field`)', '');
        foreach (config('workflow.standard_fields') as $k => $label) {
            $w("- `{$k}` — {$label}");
        }
        $w('', '## Tim dan tugas tim yang tersedia', '',
            'Kode tim dan kode tugas tim di JSON harus persis seperti tabel ini.', '',
            '| Kode tim | Tim | Tugas tim (kode — nama) | Formulir / hasil kerja | Pilihan katalog (nomor) |', '| --- | --- | --- | --- | --- |');
        foreach ($teams as $t) {
            $pk = $t->packages->map(fn ($p) => "`{$p->code}` — ".self::cell($p->name))->implode('<br>');
            $cards = $t->packages->map(fn ($p) => $p->cards->map(fn ($c) => self::cell($c->title))->implode('; ') ?: '—')->implode('<br>');
            $items = $t->packages->map(fn ($p) => $p->items->map(fn ($i) => "`{$i->id}` ".self::cell($i->name))->implode('; ') ?: '—')->implode('<br>');
            $name = self::cell($t->fullName()).($t->workers_count ? '' : ' (belum ada anggota)');
            $w("| `{$t->code}` | {$name} | {$pk} | {$cards} | {$items} |");
        }
        $w('', 'Tim bertanda "belum ada anggota" belum bisa mengerjakan langkah. Sebutkan di catatan bila Anda memakainya.', '');

        $w('## Format keluaran', '', '```json', json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '```', '');

        if ($service && $version) {
            $w("## Draf yang sedang disusun: {$service->name} (versi {$version->number})", '',
                'Bila diminta mengubah alur ini, kembalikan JSON lengkap dengan format yang sama, bukan potongan.', '',
                '```json', json_encode(['format' => 'portal-spbe/layanan-dinas', 'format_version' => 1,
                    'service' => $service->only(['name', 'category', 'description'])] + $version->definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '```', '');
        }

        $w('## Setelah JSON', '',
            'Tuliskan ringkasan alur dalam kalimat biasa dan daftar hal yang perlu dikonfirmasi ke tim (misalnya tim yang belum punya tugas tim yang cocok).', '');

        return implode("\n", $lines);
    }

    /** Contoh JSON memakai tim dan paket nyata supaya AI meniru kode yang benar. */
    private static function example($teams): array
    {
        $picks = $teams->flatMap(fn ($t) => $t->packages->map(fn ($p) => [$t->code, $p]))->take(2)->values();
        $stages = $picks->map(fn ($x, $i) => array_filter([
            'key' => 'langkah_'.chr(97 + $i), 'team' => $x[0], 'package' => $x[1]->code, 'name' => $x[1]->name,
            'after' => $i === 0 ? ['ver'] : ['langkah_a'],
        ], fn ($v) => $v !== null))->all();

        return [
            'format' => 'portal-spbe/layanan-dinas', 'format_version' => 1,
            'service' => ['name' => 'Nama layanan', 'category' => 'Kategori', 'description' => 'Deskripsi untuk OPD'],
            'verification_mode' => 'manual',
            'phases' => [[
                'key' => 'f1', 'name' => 'Nama bagian', 'opened_by' => 'submission',
                'service_cards' => [['key' => 'surat', 'title' => 'Surat permohonan', 'components' => [
                    ['key' => 'surat', 'type' => 'upload', 'label' => 'Surat permohonan bertanda tangan', 'required' => true, 'field' => 'surat_permohonan', 'verify' => true, 'verify_hint' => 'Ditandatangani kepala perangkat daerah.'],
                    ['key' => 'ringkasan', 'type' => 'note', 'label' => 'Ringkasan kebutuhan', 'required' => true, 'recipients' => $picks->pluck(0)->unique()->values()->all()],
                ]]],
                'items' => [],
                'result_label' => 'Nama hasil akhir', 'stages' => $stages,
            ]],
        ];
    }

    private static function cell(string $s): string
    {
        return str_replace(['|', "\n"], ['\|', ' '], $s);
    }

    public static function filename(?Service $service = null, ?ServiceVersion $version = null): string
    {
        return $service && $version ? 'panduan-ai-'.\Illuminate\Support\Str::slug($service->name)."-v{$version->number}.md" : 'panduan-ai-penyusun-layanan.md';
    }
}
