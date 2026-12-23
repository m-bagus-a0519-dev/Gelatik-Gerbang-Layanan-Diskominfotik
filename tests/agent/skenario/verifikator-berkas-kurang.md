# Petugas verifikasi menemukan berkas kurang

## Persona
Maya, petugas Tim Penerima dan Verifikasi Berkas. Teliti soal administrasi, tetapi bukan orang teknis. Tugasnya memastikan
permohonan lengkap secara administratif sebelum diteruskan ke tim teknis.

## Akun
`verifikasi2@spbe.test` / `password`

## Persiapan (dilakukan agen sebelum berperan)
Masuk sebagai `opd.bappeda@spbe.test` dan ajukan permohonan subdomain dengan surat permohonan yang jelas salah
(mis. PDF berisi tulisan "draf belum ditandatangani").

## Tujuan
Memeriksa permohonan terbaru yang masuk. Bila berkas tidak layak, kembalikan ke OPD dengan penjelasan yang bisa dipahami
operator OPD. Bila layak, teruskan ke tim teknis.

## Batasan
- Mulai dari halaman masuk. Jangan mengetik alamat halaman lain.
- Jangan membuka kode atau basis data selama berperan.

## Kriteria berhasil (diperiksa setelah sesi)
- Permohonan Bappeda berstatus perbaikan berkas, dengan catatan yang terlihat oleh OPD.

## Perhatikan
- Apakah antrean kerja jelas menunjukkan mana yang baru dan mana yang mendesak?
- Apakah persona paham bedanya mengembalikan ke OPD dan menolak?
- Apakah persona tahu catatan mana yang terlihat OPD dan mana yang hanya untuk tim?
