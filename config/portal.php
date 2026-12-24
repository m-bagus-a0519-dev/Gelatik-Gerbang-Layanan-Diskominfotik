<?php

return [
    // Tombol login cepat akun demo: mati kecuali dinyalakan, dan hanya bisa menyala di APP_ENV=local.
    'demo_login' => env('APP_ENV') === 'local' && env('PORTAL_DEMO_LOGIN', false),
    // Portal uji (docs/27): penanda "data tidak asli" di semua halaman dan perintah portal:sandi-uji. Jangan dinyalakan di portal asli.
    'trial' => (bool) env('PORTAL_UJI', false),
    // Proxy yang header X-Forwarded-*-nya dipercaya: IP dipisah koma. Bawaan = komputer ini saja (cukup untuk
    // Cloudflare Tunnel di komputer yang sama). '*' membuat alamat pengunjung bisa dipalsukan, jadi batas percobaan login tidak berguna.
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),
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
