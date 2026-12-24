<?php

/**
 * Nilai sistem mesin alur. Semua yang dulu tertulis langsung di kode ada di sini, supaya bisa diubah
 * tanpa menyentuh logika. Hal yang khas satu layanan TIDAK boleh ada di sini; itu milik definisi alur.
 */
return [

    // Awalan nomor tiket: {prefix}-{yymm}-{0001}
    // Awalan nomor tiket: singkatan instansi, bukan nama portal. Superadmin bisa menggantinya di Identitas portal.
    'ticket_prefix' => 'KOMINFOTIK',

    // Permohonan tanpa perubahan lebih dari N hari tampil di "Lama tidak bergerak" (sampai ada SLA resmi)
    'stalled_days' => 3,

    // Nama tahap yang ditambahkan otomatis di setiap fase
    'stage_names' => [
        'verification' => 'Verifikasi berkas',
        'consolidation' => 'Hasil akhir',
    ],

    // Pilihan status untuk aksi otomatis "inventory_status" (dipakai penyusun layanan)
    'inventory_statuses' => ['Pengembangan', 'Aktif'],

    /*
     * Aksi otomatis saat fase selesai. Kunci = nama di definisi alur (phase.on_complete.{kunci}),
     * nilai = kelas yang mengimplementasikan App\Workflow\Automations\Automation.
     * Menambah aksi baru (mis. TTE) cukup membuat kelas dan mendaftarkannya di sini.
     */
    'automations' => [
        'inventory_status' => App\Workflow\Automations\UpdateInventoryStatus::class,
    ],

    /*
     * Kartu sistem: kartu yang dibuat mesin alur sendiri, bukan oleh admin tim.
     * ":stage" dan ":team" di judul diganti otomatis.
     */
    'system_cards' => [
        'perbaikan' => [
            'title' => 'Perbaikan berkas',
            'kind' => 'request',
            'components' => [
                ['key' => 'catatan', 'type' => 'note', 'label' => 'Penjelasan perbaikan', 'required' => true],
                ['key' => 'berkas', 'type' => 'upload', 'label' => 'Berkas perbaikan', 'required' => false],
            ],
        ],
        'tanya_opd' => [
            'title' => 'Klarifikasi untuk :stage',
            'kind' => 'request',
            'components' => [
                ['key' => 'jawaban', 'type' => 'note', 'label' => 'Jawaban', 'required' => true],
                ['key' => 'lampiran', 'type' => 'upload', 'label' => 'Lampiran', 'required' => false],
            ],
        ],
        'pesan_balasan' => [
            'title' => 'Pesan dari :team',
            'kind' => 'request',
            'components' => [
                ['key' => 'balasan', 'type' => 'note', 'label' => 'Balasan', 'required' => true],
                ['key' => 'lampiran', 'type' => 'upload', 'label' => 'Lampiran', 'required' => false],
            ],
        ],
        'pesan_info' => [
            'title' => 'Pesan dari :team',
            'kind' => 'info',
            'components' => [],
        ],
        'opening' => [
            'title' => 'Lanjutkan :phase',
            'kind' => 'request',
            'components' => [
                ['key' => 'catatan', 'type' => 'note', 'label' => 'Catatan untuk Tim Verifikasi', 'required' => false],
            ],
        ],
    ],

    /*
    | Isian baku: nama bersama untuk isian yang sama di kartu layanan dan kartu paket. Kartu paket yang semua
    | isian wajibnya sudah disediakan kartu layanan (lewat isian baku yang sama) tidak dimunculkan lagi ke OPD,
    | dan tim penerima membaca nilainya dari kartu layanan.
    */
    'standard_fields' => [
        'surat_permohonan' => 'Surat permohonan',
        'ringkasan_kebutuhan' => 'Ringkasan kebutuhan',
        'nama_aplikasi' => 'Nama aplikasi',
        'dokumen_analisis' => 'Dokumen analisis kebutuhan',
        'dokumen_perencanaan' => 'Dokumen perencanaan',
        'alamat_staging' => 'Alamat lingkungan uji (staging)',
        'akun_uji' => 'Akun uji',
        'kata_sandi_uji' => 'Kata sandi akun uji',
        'skenario_uji' => 'Skenario uji',
        'manual_pengguna' => 'Manual pengguna',
        'kode_sumber' => 'Tautan kode sumber',
        'izin_uji_penetrasi' => 'Izin uji penetrasi',
        'kontak_teknis' => 'Kontak teknis',
        'nama_sistem_elektronik' => 'Nama sistem elektronik',
        'subdomain' => 'Nama subdomain',
        'ip_server' => 'Alamat IP server',
    ],

    // Titik tunggu (OPD membuka fase berikutnya): pengingat ke OPD tiap N hari, lalu Tim Verifikasi diberi tahu
    // setelah batas waktu agar bisa menutup "tidak dilanjutkan". Bisa diatur per fase: "wait": {"remind_days", "deadline_days"}.
    'wait' => ['remind_days' => 14, 'deadline_days' => 90],

    // Isian otomatis: nilai awal yang diisikan ke formulir OPD (OPD tetap bisa mengubahnya).
    'prefill_sources' => [
        'opd_name' => 'Nama Perangkat Daerah',
        'user_name' => 'Nama pengaju',
        'user_email' => 'Email pengaju',
    ],

    // Jenis berkas yang bisa dibatasi per isian unggah (F-8). Kunci = label di layar, nilai = ekstensi.
    'upload_types' => [
        'PDF' => ['pdf'],
        'Dokumen Word' => ['doc', 'docx'],
        'Lembar kerja' => ['xls', 'xlsx', 'csv'],
        'Gambar' => ['jpg', 'jpeg', 'png', 'webp'],
        'Arsip ZIP' => ['zip'],
    ],
];
