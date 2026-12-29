<?php

use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CapabilityController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Admin\MailController;
use App\Http\Controllers\Admin\OpdAccountController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\FeaturedServiceController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\IntakeController;
use App\Http\Controllers\LetterRequestController;
use App\Http\Controllers\NativeShellController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PublicStatusController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\RequestLinkController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\ServiceBuilderController;
use App\Http\Controllers\ServiceBundleController;
use App\Http\Controllers\StageController;
use App\Http\Controllers\StagePartController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

// Logo portal & halaman depan publik (tamu melihat katalog, pengguna masuk diarahkan ke /beranda).
Route::get('/', [AuthController::class, 'home']);
Route::get('/branding/logo', [BrandingController::class, 'logo']);
Route::get('/branding/icon/{variant}', [BrandingController::class, 'pwaIcon']);
Route::get('/manifest.webmanifest', [BrandingController::class, 'manifest']);
// Tautan portal membuka aplikasi pembungkus bila terpasang (docs/15 §3.5); 404 bila belum diisi di .env.
Route::get('/.well-known/assetlinks.json', [NativeShellController::class, 'android']);
Route::get('/.well-known/apple-app-site-association', [NativeShellController::class, 'ios']);

// Status dan hasil untuk pemohon tanpa akun (docs/20 §6). Mengunduh hanya lewat POST.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/status/{token}', [PublicStatusController::class, 'show']);
    Route::post('/status/{token}/hasil/{id}', [PublicStatusController::class, 'result'])->whereNumber('id');
    Route::post('/status/{token}/lampiran/{id}', [PublicStatusController::class, 'attachment'])->whereNumber('id');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/login/demo', [AuthController::class, 'demo']);
    // Pendaftaran mandiri akun OPD (docs/18 §3): hanya ada bila superadmin menyalakan sakelarnya.
    Route::middleware('feature:pendaftaran_mandiri')->group(function () {
        Route::get('/daftar', [RegisterController::class, 'create']);
        Route::post('/daftar', [RegisterController::class, 'store'])->middleware('throttle:10,10');
    });
    Route::get('/sandi/lupa', [PasswordResetController::class, 'create']);
    Route::post('/sandi/lupa', [PasswordResetController::class, 'send'])->middleware('throttle:5,1');
    Route::get('/sandi/baru/{token}', [PasswordResetController::class, 'edit']);
    Route::post('/sandi/baru', [PasswordResetController::class, 'update'])->middleware('throttle:10,1');
});
Route::get('/konfirmasi-email/{user}/{hash}', [RegisterController::class, 'confirm'])->middleware('throttle:20,1')->name('email.confirm');
// Pengalih akun demo dari menu akun (U-6): boleh saat sudah masuk; tetap 404 bila login demo mati.
Route::middleware('auth')->post('/ganti-akun-demo', [AuthController::class, 'demo']);

// Boleh dibuka pendaftar yang belum mengonfirmasi email.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/akun/sandi', [PasswordController::class, 'update'])->middleware('throttle:10,1');
    Route::get('/konfirmasi-email', [RegisterController::class, 'notice']);
    Route::post('/konfirmasi-email/kirim', [RegisterController::class, 'resend'])->middleware('throttle:3,1');
});

Route::middleware(['auth', 'email.ok'])->group(function () {
    Route::get('/beranda', DashboardController::class);

    // Perangkat yang masuk dan notifikasi perangkat (docs/14 §3, §4, §7)
    Route::get('/akun/perangkat', [DeviceController::class, 'index']);
    Route::delete('/akun/perangkat/{device}', [DeviceController::class, 'destroy']);
    Route::post('/akun/konfirmasi-sandi', [DeviceController::class, 'confirmPassword'])->middleware('throttle:10,1');
    Route::post('/akun/push', [DeviceController::class, 'subscribe'])->middleware('throttle:60,1');
    Route::delete('/akun/push', [DeviceController::class, 'unsubscribe']);

    // Permohonan (semua peran, isi disaring sesuai hak)
    Route::get('/permohonan', [RequestController::class, 'index']);
    Route::get('/permohonan/{serviceRequest}', [RequestController::class, 'show']);
    Route::post('/permohonan/{serviceRequest}/batalkan', [RequestController::class, 'cancel']);
    Route::get('/permohonan/{serviceRequest}/ekspor', [RequestController::class, 'export'])->middleware('throttle:20,1');
    Route::post('/permohonan/{serviceRequest}/pertanyaan', [InquiryController::class, 'store']);
    Route::post('/pertanyaan/{inquiry}/jawab', [InquiryController::class, 'answer']);
    Route::post('/kartu/{card}/tutup', [CardController::class, 'close']); // hak dicek di controller (tim tahap atau superadmin)

    Route::post('/kartu/{card}/respons', [CardController::class, 'respond'])->middleware('sandi.baru'); // OPD pemohon, atau Tim Verifikasi yang mewakilinya

    // Pengajuan dari surat resmi atas nama OPD (docs/20); hak dicek di App\Support\OnBehalf
    Route::get('/ajukan-surat', [LetterRequestController::class, 'choose']);
    Route::get('/ajukan-surat/{service:code}/{opd}', [LetterRequestController::class, 'form'])->withoutScopedBindings()->withTrashed();
    Route::post('/ajukan-surat/{service:code}/{opd}', [LetterRequestController::class, 'store'])->withoutScopedBindings()->withTrashed();
    Route::get('/permohonan/{serviceRequest}/surat', [LetterRequestController::class, 'scan']);
    Route::post('/permohonan/{serviceRequest}/tautan', [RequestLinkController::class, 'replace']);
    Route::delete('/permohonan/{serviceRequest}/tautan', [RequestLinkController::class, 'revoke']);
    Route::put('/hasil/{result}/pesan', [RequestLinkController::class, 'message']);

    // Titipan berkas dari bot (docs/20 §5); hak dicek di App\Support\OnBehalf
    Route::get('/titipan', [IntakeController::class, 'index']);
    Route::put('/titipan/{intake}', [IntakeController::class, 'update']);
    Route::post('/titipan/{intake}/tautkan', [IntakeController::class, 'link']);
    Route::get('/titipan/{intake}/berkas/{index}', [IntakeController::class, 'file'])->whereNumber('index');

    // OPD
    Route::middleware('role:opd')->group(function () {
        Route::get('/layanan', [RequestController::class, 'catalog']);
        Route::get('/layanan/{service:code}/ajukan', [RequestController::class, 'apply'])->withTrashed(); // layanan terhapus: halaman berpenjelasan
        Route::post('/layanan/{service:code}/ajukan', [RequestController::class, 'submit'])->middleware('sandi.baru')->withTrashed();
    });

    // Tindakan tim atas tahap. Rute bagian/penunjukan/draf harus di atas rute umum {action}.
    Route::post('/tahap/{stage}/tunjuk', [StagePartController::class, 'designate']);
    Route::post('/tahap/{stage}/draf', [StagePartController::class, 'draft']);
    Route::post('/tahap/{stage}/bagian/{part}/selesai', [StagePartController::class, 'complete'])->middleware('sandi.baru');
    Route::post('/tahap/{stage}/bagian/{part}/lewati', [StagePartController::class, 'skip']);
    Route::post('/tahap/{stage}/lewati', [StagePartController::class, 'skipStage']);
    Route::post('/tahap/{stage}/{action}', [StageController::class, 'act'])
        ->whereIn('action', ['verify', 'return', 'reject', 'accept', 'show-card', 'message', 'complete', 'send-back', 'resolve-review', 'dismiss-notice', 'consolidate', 'reassign'])->middleware('sandi.baru');
    Route::post('/item/{item}/keputusan', [StageController::class, 'decideItem']);

    // Berkas (selalu lewat pemeriksaan hak)
    Route::get('/lampiran/{attachment}', [FileController::class, 'attachment']);
    Route::get('/hasil/{result}', [FileController::class, 'result']);
    Route::get('/keluaran/{output}', [FileController::class, 'output']);
    Route::post('/hasil/{result}/terbitkan-ulang', [ResultController::class, 'reissue']);
    Route::post('/permohonan/{serviceRequest}/tidak-dilanjutkan', [ResultController::class, 'closeWait']);
    Route::get('/template/{template}', [FileController::class, 'template']);

    // Pemberitahuan kegiatan atas inisiatif dinas (bukan permohonan)
    Route::get('/pemberitahuan', [AnnouncementController::class, 'index']);
    Route::post('/pemberitahuan', [AnnouncementController::class, 'store']);
    Route::get('/pemberitahuan/{announcement}', [AnnouncementController::class, 'show']);
    Route::post('/pemberitahuan/{announcement}/terima', [AnnouncementController::class, 'acknowledge']);
    Route::post('/pemberitahuan/{announcement}/batalkan', [AnnouncementController::class, 'cancel']);

    Route::get('/notifikasi', [NotificationController::class, 'index']);
    Route::get('/notifikasi/{id}', [NotificationController::class, 'open']);
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll']);

    // Katalog tim
    Route::middleware('role:admin_web,pimpinan,pegawai')->get('/tim', [TeamController::class, 'index']);
    Route::middleware('kewenangan:tim.kelola')->group(function () {
        Route::post('/tim', [TeamController::class, 'store']);
        Route::put('/tim/{team}', [TeamController::class, 'update']);
    });
    // Pengelola paket ditunjuk koordinator tim (atau admin website/superadmin); hak dicek di controller.
    Route::middleware('role:admin_web,pegawai')->put('/tim/{team}/pengelola-paket', [TeamController::class, 'packageManagers']);
    Route::middleware('role:admin_web,pimpinan,pegawai')->group(function () {
        Route::get('/paket', [PackageController::class, 'index']);
        Route::post('/paket', [PackageController::class, 'store']);
        Route::get('/paket/{package}', [PackageController::class, 'edit']);
        Route::put('/paket/{package}', [PackageController::class, 'update']);
        Route::post('/paket/{package}/template', [PackageController::class, 'storeTemplate']);
    });

    // Penyusun layanan dinas & pengaturan layanan unggulan
    Route::middleware('kewenangan:layanan.kelola')->prefix('penyusun')->group(function () {
        Route::get('/unggulan', [FeaturedServiceController::class, 'index']);
        Route::put('/unggulan', [FeaturedServiceController::class, 'update']);
        Route::get('/', [ServiceBuilderController::class, 'index']);
        Route::post('/', [ServiceBuilderController::class, 'store']);
        Route::get('/bundel', [ServiceBundleController::class, 'export'])->middleware('throttle:20,1');
        Route::post('/bundel/periksa', [ServiceBundleController::class, 'preview'])->middleware('throttle:20,1');
        Route::post('/bundel', [ServiceBundleController::class, 'import'])->middleware('throttle:20,1');
        Route::get('/{service}/versi/{version}', [ServiceBuilderController::class, 'edit']);
        Route::put('/{service}/versi/{version}', [ServiceBuilderController::class, 'update']);
        Route::post('/{service}/versi/{version}/periksa', [ServiceBuilderController::class, 'check']);
        Route::post('/{service}/versi/{version}/terbitkan', [ServiceBuilderController::class, 'publish']);
        Route::post('/{service}/versi/{version}/draf', [ServiceBuilderController::class, 'draft']);
        Route::get('/{service}/versi/{version}/ekspor', [ServiceBuilderController::class, 'export']);
        Route::post('/{service}/versi/{version}/impor', [ServiceBuilderController::class, 'import']);
        Route::delete('/{service}/versi/{version}', [ServiceBuilderController::class, 'discard']);
        Route::delete('/{service}', [ServiceBuilderController::class, 'destroy']);
        Route::post('/{service}/pulihkan', [ServiceBuilderController::class, 'restore'])->withTrashed();
        Route::post('/{service}/ubah', [ServiceBuilderController::class, 'change']);
        Route::put('/{service}/jalur', [ServiceBuilderController::class, 'channels']);
        Route::post('/{service}/tampilkan', [ServiceBuilderController::class, 'toggle']);
    });

    // Administrasi (kewenangan: docs/19). Jenis akun yang boleh dikelola diperiksa lagi di App\Support\AccountAccess.
    Route::middleware('kewenangan:akun_opd.kelola,akun_internal.kelola')->group(function () {
        Route::get('/admin/pengguna', [UserController::class, 'index']);
        Route::post('/admin/pengguna', [UserController::class, 'store']);
        Route::put('/admin/pengguna/{user}', [UserController::class, 'update']);
        Route::post('/admin/pengguna/{user}/keluarkan', [DeviceController::class, 'revokeAll']);
    });
    Route::middleware('kewenangan:akun_opd.kelola')->group(function () {
        Route::post('/admin/pengguna/{user}/verifikasi', [OpdAccountController::class, 'verify']);
        Route::put('/admin/pengguna/{user}/admin-opd', [OpdAccountController::class, 'admin']);
        Route::post('/admin/akun-opd/spam', [OpdAccountController::class, 'spam']);
    });
    Route::middleware('role:superadmin')->put('/admin/pengguna/{user}/kewenangan', [CapabilityController::class, 'update']);
    Route::middleware('kewenangan:sakelar.kelola')->group(function () {
        Route::get('/admin/sakelar', [SystemController::class, 'switches']);
        Route::put('/admin/sakelar/{switch}', [SystemController::class, 'updateSwitch']);
        Route::put('/admin/hari-kerja', [SystemController::class, 'workingDays']);
    });
    Route::middleware('kewenangan:api.kelola')->prefix('admin/akses-api')->group(function () {
        Route::get('/', [ApiKeyController::class, 'index']);
        Route::post('/', [ApiKeyController::class, 'store']);
        Route::put('/{key}', [ApiKeyController::class, 'update']);
        Route::put('/{key}/status', [ApiKeyController::class, 'state']);
        Route::post('/{key}/rahasia-webhook', [ApiKeyController::class, 'secret']);
    });
    Route::middleware('kewenangan:sistem.konfigurasi')->group(function () {
        Route::get('/admin/email', [MailController::class, 'edit']);
        Route::put('/admin/email', [MailController::class, 'update']);
        Route::put('/admin/notifikasi', [MailController::class, 'notifications']);
        Route::post('/admin/notifikasi/uji', [MailController::class, 'testPush'])->middleware('throttle:10,1');
        Route::post('/admin/email/uji', [MailController::class, 'test'])->middleware('throttle:10,1');
    });
    Route::middleware('kewenangan:audit.lihat')->get('/admin/audit', [SystemController::class, 'audit']);
    Route::middleware('kewenangan:tampilan.kelola')->group(function () {
        Route::get('/admin/identitas', [BrandingController::class, 'edit']);
        Route::post('/admin/identitas', [BrandingController::class, 'update']);
    });
});
