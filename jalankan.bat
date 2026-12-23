@echo off
rem ================================================================
rem  Jalankan web Gelatik (prototype) di http://127.0.0.1:8000
rem  Klik dua kali file ini. Tutup jendela ini untuk menghentikan web.
rem  Yang belum ada disiapkan otomatis: vendor, .env, APP_KEY, database.
rem ================================================================
title Gelatik - server
cd /d "%~dp0"

where php >nul 2>&1
if errorlevel 1 (
    echo [X] PHP tidak ditemukan. Pasang PHP 8.4.1+ dan tambahkan ke PATH.
    pause
    exit /b 1
)
php -r "exit(PHP_VERSION_ID >= 80401 ? 0 : 1);" >nul 2>&1
if errorlevel 1 (
    echo [X] Versi PHP terlalu lama. Dibutuhkan PHP 8.4.1 atau lebih baru. Cek dengan: php -v
    pause
    exit /b 1
)

if not exist "vendor\autoload.php" (
    where composer >nul 2>&1
    if errorlevel 1 (
        echo [X] Folder vendor belum ada dan Composer tidak ditemukan. Pasang Composer dulu.
        pause
        exit /b 1
    )
    echo [..] Memasang paket PHP ^(composer install^)...
    call composer install --no-interaction
    if errorlevel 1 (
        echo [X] composer install gagal.
        pause
        exit /b 1
    )
)

if not exist ".env" (
    echo [..] Membuat .env dari .env.example...
    copy /y ".env.example" ".env" >nul
)

findstr /r /c:"^APP_KEY=base64:" ".env" >nul
if errorlevel 1 (
    echo [..] Membuat APP_KEY...
    call php artisan key:generate --force
)

if not exist "database\database.sqlite" (
    echo [..] Membuat database baru beserta data demo...
    type nul > "database\database.sqlite"
    call php artisan migrate --seed --force
    rem docs/09 poin 8: ubah item dan kartu paket contoh ke model Kebutuhan + Hasil kerja.
    call php artisan portal:migrasi-tugas-tim
) else (
    rem Database sudah ada: hanya jalankan migrasi baru, data tidak dihapus.
    call php artisan migrate --force
    call php artisan portal:migrasi-tugas-tim
)
if errorlevel 1 (
    echo [X] Migrasi database gagal. Lihat pesan di atas.
    pause
    exit /b 1
)

if not exist "public\build\manifest.json" (
    where npm >nul 2>&1
    if errorlevel 1 (
        echo [X] Tampilan belum dibangun dan npm tidak ditemukan. Pasang Node.js 20+ lalu jalankan ulang.
        pause
        exit /b 1
    )
    echo [..] Membangun tampilan ^(npm install + npm run build^)...
    call npm install
    call npm run build
)

call php artisan optimize:clear >nul

echo.
echo  Web berjalan di:
echo    - Komputer ini : http://127.0.0.1:8000
for /f "tokens=2 delims=:" %%I in ('ipconfig ^| findstr /i "IPv4" 2^>nul') do (
    for /f "tokens=*" %%J in ("%%I") do echo    - Jaringan LAN : http://%%J:8000
)
echo  Catatan: jika akses dari HP terblokir, izinkan port 8000 di Windows Firewall.
echo  Login cepat akun demo tersedia di halaman login ^(password: password^).
echo  Reset data demo: php artisan migrate:fresh --seed lalu php artisan portal:migrasi-tugas-tim
echo  Tutup jendela ini atau tekan Ctrl+C untuk berhenti.
echo.

rem Buka browser setelah server sempat menyala.
start "" /b cmd /c "ping -n 3 127.0.0.1 >nul & start "" http://127.0.0.1:8000"

rem Batas unggah 25 MB untuk server lokal (lihat config\php\portal.ini); tanda ; di depan mempertahankan pengaturan PHP bawaan.
set "PHP_INI_SCAN_DIR=;%~dp0config\php"
call php artisan serve --host=0.0.0.0 --port=8000 --no-reload
pause
