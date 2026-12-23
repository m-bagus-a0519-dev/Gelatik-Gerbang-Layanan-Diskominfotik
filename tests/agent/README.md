# Agen penguji (uji persona)

Folder ini berisi skenario untuk **agen AI yang berperan sebagai pengguna** portal: operator OPD yang baru pertama kali
datang, anggota tim, petugas verifikasi, koordinator, admin website, pimpinan. Agen memakai portal lewat peramban seperti manusia,
lalu menulis laporan: di mana ia ragu, salah klik, atau tidak menemukan jalan.

Tidak ada kode aplikasi yang ditambahkan untuk agen ini. Agen hanya memakai yang sudah ada: login demo, data contoh dari
seeder, dan halaman portal. Folder `tests/` tidak dimuat aplikasi dan tidak ikut paket rilis.

## Aturan keamanan (wajib)

1. Hanya untuk portal **lokal** (`http://127.0.0.1:8000` atau `http://localhost:8000`) dengan **data contoh**.
2. Jangan pernah diarahkan ke server bersama, staging berisi data asli, atau produksi.
3. Agen berhenti bila `.env` tidak menunjukkan `APP_ENV=local`, atau bila `PORTAL_DEMO_LOGIN=false`.
4. Akun yang dipakai hanya akun demo `@spbe.test` dengan kata sandi `password`.

## Menjalankan dengan Claude Code

1. Jalankan portal: klik dua kali `jalankan.bat` (atau `php artisan serve --port=8000`).
2. Di folder proyek, buka Claude Code dengan integrasi Chrome: `claude --chrome` (atau ketik `/chrome` di sesi yang sudah jalan).
   Integrasi Chrome perlu masuk lewat `/login` dan tidak berjalan di WSL; jalankan Claude Code langsung di Windows.
   Batasi izin situs ekstensi Claude in Chrome ke `127.0.0.1` / `localhost`.
3. Panggil skill: `/uji-persona opd-pse-pertama` (nama berkas skenario tanpa `.md`).
   Tambahkan `reset` untuk mengosongkan data dulu: `/uji-persona opd-pse-pertama reset`.
4. Laporan tersimpan di `tests/agent/laporan/`.

Tanpa ekstensi Chrome, Claude Code bisa memakai server MCP Playwright sebagai peramban. Skrip Playwright yang sudah ada
di `tests/browser/` tetap dipakai untuk uji regresi yang pasti; agen persona untuk menemukan masalah yang belum terpikir.

## Menulis skenario baru

Salin salah satu berkas di `skenario/`. Isi bagian:

- **Persona**: siapa, seberapa paham komputer, apa yang ia tahu dan tidak tahu.
- **Akun**: email demo.
- **Tujuan**: apa yang ingin dicapai, dalam bahasa pengguna. **Jangan sebut nama menu atau tombol**; yang diuji justru
  apakah pengguna bisa menemukannya sendiri.
- **Batasan**: hal yang tidak boleh dilakukan persona.
- **Kriteria berhasil**: diperiksa agen setelah sesi persona selesai (boleh lewat basis data atau halaman lain).
- **Perhatikan**: hal yang ingin diketahui dari sesi ini.

Persona saling memengaruhi data (permohonan yang dibuat satu persona dilihat persona lain). Jalankan berurutan, bukan
paralel, kecuali skenarionya jelas tidak menyentuh data yang sama. Rute `/login` dibatasi 10 kali per menit.
