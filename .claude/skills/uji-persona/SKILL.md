---
name: uji-persona
description: Menjalankan satu skenario uji persona dari tests/agent/skenario di portal lokal lewat peramban, lalu menulis laporan ke tests/agent/laporan. Hanya untuk portal lokal dengan data contoh.
argument-hint: <nama-skenario> [reset]
disable-model-invocation: true
---

# Uji persona

Anda berperan sebagai pengguna portal sesuai skenario, memakai portal lewat peramban seperti manusia, lalu melaporkan
di mana pengguna seperti itu akan ragu atau tersesat. Tujuannya menemukan masalah kegunaan dan galat, **bukan** sekadar
menyelesaikan tugas.

Argumen: `$ARGUMENTS`. Kata pertama = nama berkas di `tests/agent/skenario/` (tanpa `.md`). Bila ada kata `reset`,
data contoh diatur ulang dulu. Tanpa argumen: tampilkan daftar skenario lalu tanya mana yang dijalankan.

## 1. Pemeriksaan keamanan (wajib, berhenti bila gagal)

1. Baca `.env`. Lanjut hanya bila `APP_ENV=local` dan `PORTAL_DEMO_LOGIN` tidak bernilai `false`.
2. Alamat portal hanya `http://127.0.0.1:8000` atau `http://localhost:8000` (atau nilai `PORTAL_URL` di lingkungan
   bila mengarah ke `127.0.0.1`/`localhost`). Jangan pernah membuka alamat lain di peramban selama skill ini berjalan.
3. Pastikan portal menyala (`curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:8000/login` = 200). Bila mati,
   jalankan `php artisan serve --port=8000` di latar belakang. Bila `public/build` belum ada, jalankan `npm run build`.
4. Bila ada `reset`: `php artisan migrate:fresh --seed`. Tanpa `reset`, jangan mengatur ulang data.

## 2. Siapkan peramban

Pakai integrasi Chrome Claude Code bila tersedia (sesi dibuka dengan `claude --chrome` atau `/chrome`); buka tab baru.
Bila tidak tersedia, pakai server MCP Playwright bila terpasang. Bila keduanya tidak ada, berhenti dan jelaskan cara
mengaktifkannya (lihat `tests/agent/README.md`).

## 3. Persiapan skenario

Baca berkas skenario. Bila ada bagian **Persiapan**, kerjakan dulu sebagai pengguna lain yang disebut di sana, lewat
peramban, dan catat langkahnya.

## 4. Berperan

Masuk sebagai akun persona dari halaman `/login`, lalu kejar **Tujuan** dengan aturan ini:

- Pikirkan dan bertindak seperti persona: pengetahuan, kesabaran, dan istilah yang ia pahami. Jangan memakai
  pengetahuan Anda tentang kode, nama rute, atau struktur basis data.
- Jangan membuka kode, basis data, atau log selama berperan. Jangan mengetik alamat selain `/login`.
- Setiap kali ragu, salah klik, mundur, atau menebak: catat **di mana**, **apa yang dicari**, **apa yang terlihat**, dan
  **apa yang akhirnya dilakukan**.
- Periksa pesan galat konsol peramban setelah setiap halaman penting; catat yang muncul.
- Bila buntu lebih dari ±5 langkah untuk satu sub-tujuan, catat sebagai **buntu** lalu lanjut ke sub-tujuan berikutnya.
- Ambil tangkapan layar pada titik ragu dan simpan ke `tests/agent/laporan/gambar/` bila alat peramban mendukung.

## 5. Periksa hasil

Setelah selesai berperan, kembali menjadi pengembang. Periksa **Kriteria berhasil** (boleh lewat basis data
`database/database.sqlite`, halaman akun lain, atau berkas unduhan). Jangan mengubah kode pada tahap ini.

## 6. Tulis laporan

Simpan ke `tests/agent/laporan/<YYYY-MM-DD>-<nama-skenario>.md` dengan susunan:

```markdown
# Uji persona: <judul skenario> — <tanggal>

**Hasil:** berhasil | sebagian | gagal — satu kalimat alasannya.

## Persiapan
(langkah persiapan, bila ada)

## Jejak persona
| # | Halaman | Yang dilakukan | Catatan persona |
| --- | --- | --- | --- |

## Temuan
| # | Jenis | Tingkat | Di mana | Masalah | Usulan |
| --- | --- | --- | --- | --- | --- |
(Jenis: kegunaan / galat / teks / akses. Tingkat: tinggi = persona gagal mencapai tujuan; sedang = berhasil tapi
dengan menebak; rendah = kosmetik.)

## Kriteria berhasil
- [x] / [ ] setiap kriteria, dengan bukti singkat.

## Galat konsol
(daftar atau "tidak ada")

## Usulan uji regresi
Temuan mana yang layak dijadikan tes tetap (PHPUnit atau `tests/browser/`), dan apa yang dites.
```

Setelah laporan tertulis, ringkas 3–5 temuan terpenting ke pengguna dan **tanyakan** sebelum memperbaiki kode apa pun.
Bila pengguna setuju memperbaiki, ikuti `AGENTS.md` (termasuk tes wajib) dan tambahkan uji regresi untuk temuan itu.
