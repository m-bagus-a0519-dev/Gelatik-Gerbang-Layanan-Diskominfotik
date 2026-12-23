<?php

return [
    // Tombol login cepat akun demo. WAJIB false di produksi.
    'demo_login' => env('PORTAL_DEMO_LOGIN', env('APP_ENV') !== 'production'),
    // Proxy yang header X-Forwarded-*-nya dipercaya: '*' (lokal/tunnel) atau IP proxy dipisah koma (produksi).
    'trusted_proxies' => env('TRUSTED_PROXIES', '*'),
    // Aplikasi pembungkus (docs/15). Kosong = belum dipakai.
    'fcm_credentials' => env('FCM_CREDENTIALS'),
    'android_package' => env('ANDROID_PACKAGE'),
    'android_fingerprints' => env('ANDROID_SHA256'),
    'ios_app_id' => env('IOS_APP_ID'),
    // Ukuran maksimal unggahan (KB)
    'max_upload_kb' => 20480,

    // Teks hero halaman depan bawaan. Admin bisa menggantinya di menu Layanan unggulan.
    'hero' => [
        'badge' => 'Portal layanan teknis Pemerintah Provinsi Lampung',
        'title' => 'Ajukan sekali.',
        'highlight' => 'Pantau sampai tuntas.',
        'description' => 'Satu pintu pengajuan layanan teknis Diskominfotik untuk seluruh Perangkat Daerah — dari verifikasi berkas, pengerjaan tim teknis, hingga hasil akhir yang terukur.',
    ],

    // Identitas bawaan. Superadmin bisa menggantinya di menu Identitas portal (tabel site_settings).
    'branding' => [
        'name' => 'Gelatik',
        'subtitle' => 'Gerbang Layanan Diskominfotik',
        'institution' => 'Dinas Komunikasi, Informatika, dan Statistik Provinsi Lampung',
        'contact' => '',
        'logo_max_kb' => 1024,
        'logo_mimes' => ['png', 'jpg', 'jpeg', 'webp'],
    ],
];
