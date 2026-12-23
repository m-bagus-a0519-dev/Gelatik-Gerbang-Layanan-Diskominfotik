@echo off
rem ================================================================
rem  Jalankan Cloudflare Quick Tunnel (*.trycloudflare.com) ke port 8000
rem  Pastikan jalankan.bat sudah berjalan terlebih dahulu.
rem  Klik dua kali file ini. Tutup jendela ini untuk menghentikan tunnel.
rem ================================================================
title Gelatik - Cloudflare Tunnel
cd /d "%~dp0"

set "CF_BIN="
where cloudflared >nul 2>&1
if not errorlevel 1 (
    set "CF_BIN=cloudflared"
) else if exist "C:\Program Files (x86)\cloudflared\cloudflared.exe" (
    set "CF_BIN=C:\Program Files (x86)\cloudflared\cloudflared.exe"
) else if exist "C:\Program Files\cloudflared\cloudflared.exe" (
    set "CF_BIN=C:\Program Files\cloudflared\cloudflared.exe"
)

if "%CF_BIN%"=="" (
    echo [X] cloudflared tidak ditemukan di PATH maupun Program Files.
    echo     Pasang lewat: winget install Cloudflare.cloudflared
    pause
    exit /b 1
)

netstat -ano | findstr /r ":8000 .*LISTENING" >nul 2>&1
if errorlevel 1 (
    echo [!] Server web di port 8000 belum terdeteksi berjalan.
    echo     Jalankan dulu jalankan.bat di jendela terpisah agar tunnel tidak error 502.
    echo.
)

rem --- Peringatan keamanan: tunnel membuat portal bisa dibuka siapa pun yang tahu alamatnya ---
rem Sama dengan config/portal.php: PORTAL_DEMO_LOGIN menentukan; bila tidak diisi, hanya mati saat APP_ENV=production.
set "DEMO_AKTIF=ya"
if exist ".env" (
    findstr /r /i /c:"^APP_ENV=production" ".env" >nul 2>&1 && set "DEMO_AKTIF=tidak"
    findstr /r /i /c:"^PORTAL_DEMO_LOGIN=" ".env" >nul 2>&1 && set "DEMO_AKTIF=ya"
    findstr /r /i /c:"^PORTAL_DEMO_LOGIN=false" ".env" >nul 2>&1 && set "DEMO_AKTIF=tidak"
)
echo.
echo  ================================ PERHATIAN ================================
echo   Alamat *.trycloudflare.com bersifat PUBLIK: siapa pun yang tahu alamatnya
echo   bisa membuka portal ini dari internet.
echo   - Akun contoh memakai kata sandi "password" dan bisa dipakai masuk dari luar.
if "%DEMO_AKTIF%"=="ya" (
echo   - Login cepat akun demo SEDANG AKTIF: tombol masuk sebagai superadmin
echo     terlihat oleh siapa pun. Matikan dengan PORTAL_DEMO_LOGIN=false di .env
echo     lalu jalankan ulang jalankan.bat.
)
echo   - Jangan pakai data asli. Tutup tunnel segera setelah selesai menguji.
echo  ===========================================================================
echo.
set "LANJUT="
set /p "LANJUT=Ketik YA untuk tetap membuka tunnel: "
if /i not "%LANJUT%"=="YA" (
    echo Dibatalkan.
    pause
    exit /b 1
)

echo.
echo  Membuka Cloudflare Tunnel ke http://127.0.0.1:8000 ...
echo  Salin alamat https://....trycloudflare.com yang muncul di bawah untuk akses HTTPS / uji PWA di HP.
echo  Tutup jendela ini atau tekan Ctrl+C untuk berhenti.
echo.

"%CF_BIN%" tunnel --url http://127.0.0.1:8000
pause
