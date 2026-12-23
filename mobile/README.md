# Aplikasi pembungkus (docs/15, kerangka)

Cangkang tipis yang memuat portal web yang sama. **Belum pernah dibangun atau diuji**, karena butuh akun Play Console,
Apple Developer, Firebase, dan alamat HTTPS portal. Sisi portalnya sudah siap.

## Android tanpa kode (TWA)

1. Ganti `ALAMAT-PORTAL` di `twa/twa-manifest.json`.
2. `npx @bubblewrap/cli build` di folder `twa` (membuat kunci penandatanganan; simpan di brankas dinas, **jangan** di repo).
3. Isi `ANDROID_PACKAGE` dan `ANDROID_SHA256` di `.env` portal. Alamat `/.well-known/assetlinks.json` harus terbuka.

Notifikasinya memakai Web Push yang sama dengan PWA.

## iOS dan Android dengan plugin (Capacitor)

1. Ganti `ALAMAT-PORTAL` di `capacitor/capacitor.config.ts`, lalu `npm install` dan `npx cap add ios` (perlu Mac dan Xcode).
2. Firebase: unduh kunci akun layanan, simpan di luar folder `public`, isi alamat berkasnya di `FCM_CREDENTIALS`. Untuk iOS,
   unggah kunci APNs ke Firebase dan pasang Firebase Messaging di proyek Xcode, karena portal mengirim lewat **token FCM**.
   Tanpa itu plugin memberi token APNs yang tidak bisa dipakai portal.
3. Isi `IOS_APP_ID` (`TIMID.id.go.lampungprov.gelatik`) dan nyalakan Associated Domains di Xcode.

Yang belum ada: unduhan berkas lewat berbagi native dan biometrik (docs/15 §3.6 dan §2).
