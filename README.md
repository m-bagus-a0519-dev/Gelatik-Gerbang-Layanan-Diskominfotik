# Gelatik — Gerbang Layanan Diskominfotik (Prototype 2)

Portal permohonan layanan teknis Dinas Komunikasi, Informatika, dan Statistik Provinsi Lampung untuk Perangkat Daerah (OPD).
Prototype ini menerapkan **konsep modular**: alur setiap layanan disusun admin website dari blok tim, paket, item, dan kartu, lalu
dijalankan oleh **satu mesin alur**. Layanan baru tidak perlu koding.

![Halaman permohonan dari sisi tim](docs/screenshots/07-tim-permohonan.png)

## Teknologi

Laravel 13 (PHP 8.4.1+), Inertia 3 + React 19 (TypeScript), Tailwind 4, React Flow + ELK.js (editor diagram), dnd-kit (mode kolom),
SQLite untuk pengembangan (PostgreSQL untuk produksi). Rinciannya di `AGENTS.md`.

## Menjalankan

Kebutuhan: PHP 8.4.1+ (pdo_sqlite, mbstring, fileinfo), Composer, Node.js 20+.

```bash
composer install
npm install
npm run build            # atau `npm run dev` saat mengembangkan tampilan
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # Windows: type nul > database\database.sqlite
php artisan migrate:fresh --seed
php artisan portal:migrasi-tugas-tim   # tugas tim contoh ke model baru (docs/09 poin 8)
php artisan serve
```

Di Windows cukup klik dua kali `jalankan.bat`. Buka http://localhost:8000 dan pilih akun di bagian **Akun demo** (kata sandi semua: `password`).

| Akun | Peran |
| --- | --- |
| opd.bkd@, opd.dinkes@, opd.bappeda@spbe.test | Admin OPD (BKD, Dinas Kesehatan, Bappeda): melihat semua permohonan OPD-nya |
| opd.dinkes2@spbe.test | Pegawai Dinas Kesehatan yang belum terverifikasi: hanya melihat permohonannya sendiri |
| verifikasi@, verifikasi2@spbe.test | Tim Penerima dan Verifikasi Berkas |
| ids@, uji.fungsi@, uji.integrasi@, uji.beban@, uji.keamanan@, pse@, infra@, sandi@spbe.test | Admin tim/sub-tim layanan |
| pimpinan@, ketua@spbe.test | Pimpinan umum (melihat semua, bisa bertanya/menegur) |
| koordinator.kiuf@spbe.test | Koordinator Tim KIUF (melihat tim dan sub-timnya) |
| adminweb@spbe.test | Admin website (Bidang Tata Kelola SPBE): penyusun layanan, tim, akun OPD |
| superadmin@spbe.test | Superadmin: semua akun, kewenangan tambahan, email dan pendaftaran, sakelar, audit, intervensi |

Data contoh berisi 6 permohonan di berbagai titik alur, termasuk "Aplikasi Rujukan Pasien Terpadu" yang sudah sampai fase serah terima.
Reset data: `php artisan migrate:fresh --seed` lalu `php artisan portal:migrasi-tugas-tim`. Login demo **wajib dimatikan di produksi** (`PORTAL_DEMO_LOGIN=false`). `jalankan-tunnel.bat` membuka portal ke alamat publik: skrip menampilkan peringatan dan meminta konfirmasi; matikan login demo, jangan pakai data asli, dan tutup tunnel setelah menguji. Di produksi isi `TRUSTED_PROXIES` dengan IP proxy.

Pendaftaran mandiri bawaan mati: atur server email dulu di menu **Email dan pendaftaran**, kirim email uji, lalu nyalakan. `APP_URL` harus alamat portal yang sebenarnya. Pendaftar yang tidak mengonfirmasi email dihapus setelah 7 hari oleh penjadwal (`php artisan schedule:run` tiap menit lewat cron).

**Akses API** untuk bot dan agen AI bawaan mati. Superadmin menyalakannya di menu **Akses API**, dan admin website memilih mode bot tiap layanan di penyusun. Pengiriman ulang webhook butuh penjadwal yang sama. Panduan pembuat bot: `docs/25-panduan-api-bot.md`.

**Notifikasi perangkat** dinyalakan superadmin di menu **Email dan notifikasi**. Peramban hanya mengizinkannya lewat HTTPS (atau `localhost`). **API Aplikasi** dan **Tema** juga bawaan mati.

Penjadwal di server (cron tiap menit): `php artisan schedule:run`. Tanpanya pengingat, kabar tertahan, dan pengiriman ulang webhook tidak berjalan.

## Tes

```bash
php artisan test         # 20 tes: mesin alur (3 fase lengkap, paralel, tinjau ulang, pembatalan, darurat) + hak akses HTTP
npm run types            # pemeriksaan TypeScript
```

## Dokumentasi

| File | Isi |
| --- | --- |
| `docs/01-cara-menguji.md` | Skenario role-play langkah demi langkah untuk menguji proses bisnis |
| `docs/02-mesin-alur.md` | Format definisi alur (JSON), status tahap, aturan, tabel data |
| `docs/03-panduan-ai-rancang-alur.md` | Panduan untuk AI mana pun agar bisa membantu merancang alur, keluarannya bisa diimpor |
| `docs/04-status-dan-rencana.md` | Apa yang sudah dan belum ada, beda dengan dokumen spesifikasi |
| `docs/25-panduan-api-bot.md` | Cara menyambungkan bot dan agen AI ke portal |
| `docs/26-panduan-api-aplikasi.md` | Cara menyambungkan aplikasi HP lewat login pengguna |
| `mobile/README.md` | Kerangka aplikasi pembungkus Android/iOS |
| `AGENTS.md` | Panduan untuk AI di IDE (Claude Code, Cursor, Copilot) |
