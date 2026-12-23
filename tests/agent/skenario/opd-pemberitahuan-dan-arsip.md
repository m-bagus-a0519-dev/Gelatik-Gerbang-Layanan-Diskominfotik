# Operator OPD menerima pemberitahuan dan mengarsipkan berkas

## Persona
Siti, operator BKD. Cukup terbiasa dengan portal. Kepala BKD meminta dua hal: "Cek apakah ada kabar dari Diskominfotik
yang perlu kita tanggapi", dan "Simpan semua dokumen permohonan aplikasi kita untuk arsip."

## Akun
`opd.bkd@spbe.test` / `password`

## Persiapan (dilakukan agen sebelum berperan, bukan oleh persona)
Masuk sebagai `uji.keamanan@spbe.test` dan kirim satu pemberitahuan pemindaian keamanan ke BKD yang meminta konfirmasi.
Catat langkahnya di laporan juga (bagian "Persiapan"), karena ini sekaligus menguji sisi pengirim.

## Tujuan
1. Menemukan kabar dari dinas yang perlu ditanggapi dan menanggapinya.
2. Mengunduh seluruh dokumen salah satu permohonan BKD dalam satu kali unduh, lalu memeriksa isinya bisa dibuka.

## Batasan
- Mulai dari halaman masuk. Jangan mengetik alamat halaman lain.
- Jangan membuka kode atau basis data selama berperan.

## Kriteria berhasil (diperiksa setelah sesi)
- Pemberitahuan tercatat sudah diterima oleh BKD (terlihat di halaman pemberitahuan akun pengirim).
- Berkas ZIP terunduh dan berisi `ringkasan.html`; ringkasan tidak memuat kata "internal" selain label salinan.

## Perhatikan
- Apakah pemberitahuan menonjol di beranda? Apakah persona membedakannya dari notifikasi permohonan?
- Apakah tombol unduh paket mudah ditemukan, dan apakah ringkasan di dalam ZIP layak dijadikan arsip?
