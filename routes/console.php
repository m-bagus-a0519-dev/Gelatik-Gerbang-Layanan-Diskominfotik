<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat titik tunggu: OPD diingatkan membuka fase berikutnya; lewat batas waktu, Tim Verifikasi diberi tahu.
Artisan::command('portal:pengingat', function () {
    if (! \App\Models\FeatureSwitch::enabled('pengingat_titik_tunggu')) {
        $this->info('Sakelar pengingat_titik_tunggu nonaktif; tidak ada pengingat dikirim.');

        return;
    }
    $n = \App\Workflow\WaitReminders::run();
    $this->info("Pengingat ke OPD: {$n['reminded']}, lewat batas waktu: {$n['overdue']}.");
})->purpose('Kirim pengingat titik tunggu (jalankan harian)');

Schedule::command('portal:pengingat')->dailyAt('08:05');

// Hitung ulang statistik durasi langkah 90 hari terakhir untuk perkiraan giliran (docs/14 §8).
Artisan::command('portal:statistik-langkah', function () {
    $stats = \App\Support\StageStats::rebuild();
    $ready = collect($stats)->filter(fn ($s) => $s['avg_days'] !== null)->count();
    $this->info('Statistik langkah diperbarui: '.count($stats)." pasangan layanan/langkah ({$ready} memenuhi minimal ". \App\Support\StageStats::MIN_SAMPLES .' sampel).');
})->purpose('Hitung cache harian rata-rata durasi langkah 90 hari terakhir (docs/14)');

Schedule::command('portal:statistik-langkah')->dailyAt('02:00');

// Migrasi bertahap item & kartu paket lama ke model tunggal Kebutuhan + Hasil kerja (docs/09 poin 8).
Artisan::command('portal:migrasi-tugas-tim', function () {
    $r = \App\Workflow\LegacyTaskMigrator::migrateAll();
    $this->info("Migrasi selesai: {$r['packages']} tugas tim diperbarui ({$r['items']} item katalog, {$r['cards']} isian kartu, {$r['outputs']} hasil OPD). Snapshot layanan terbit tidak diubah.");
})->purpose('Konversi item dan kartu paket lama ke model Kebutuhan + Hasil kerja (idempoten)');

// Pendaftar mandiri yang tidak mengonfirmasi email dalam 7 hari dihapus (docs/18 §3).
Artisan::command('portal:bersihkan-pendaftar', function () {
    $n = \App\Support\AccountCleanup::unconfirmed();
    if ($n > 0) {
        \App\Models\Activity::log(null, 'opd_cleanup', "{$n} pendaftar yang tidak mengonfirmasi email dihapus otomatis.", true);
    }
    $this->info("Pendaftar dihapus: {$n}.");
})->purpose('Hapus pendaftar mandiri yang tidak mengonfirmasi email (jalankan harian)');

Schedule::command('portal:bersihkan-pendaftar')->dailyAt('02:30');

// Titipan berkas dari bot yang 30 hari belum ditangani diingatkan ke Tim Verifikasi; tidak dihapus (docs/20 §5).
Artisan::command('portal:titipan', function () {
    $this->info('Titipan yang diingatkan: '.\App\Integration\Intakes::remind().'.');
})->purpose('Ingatkan titipan berkas yang lama belum ditangani (jalankan harian)');

Schedule::command('portal:titipan')->dailyAt('08:10');

// Langkah yang melewati batas tertahan dikabarkan ke pengawas, sekali per langkah (docs/14 §4).
Artisan::command('portal:tertahan', function () {
    $this->info('Langkah tertahan yang dikabarkan: '.\App\Workflow\StallNotices::run().'.');
})->purpose('Kabari pengawas tentang langkah yang tertahan (jalankan tiap hari kerja)');

Schedule::command('portal:tertahan')->weekdays()->at('08:20');

// Perangkat yang masa ingatnya habis.
Schedule::call(fn () => \App\Models\UserDevice::where('expires_at', '<', now())->delete())->name('bersihkan-perangkat')->dailyAt('02:50');

// Catatan panggilan API dan agen disimpan 180 hari.
Schedule::call(fn () => \App\Models\ApiCall::where('created_at', '<', now()->subDays(180))->delete())->name('bersihkan-panggilan-api')->dailyAt('02:40');

// Memindahkan susunan layanan antar portal tanpa lewat layar (docs/27).
Artisan::command('portal:ekspor-layanan {berkas}', function (string $berkas) {
    $tmp = \App\Support\Bundle\ServiceBundle::build();
    \Illuminate\Support\Facades\File::move($tmp, $berkas);
    $this->info("Tersimpan di {$berkas}.");
})->purpose('Ekspor semua layanan, tim, tugas tim, dan template ke satu berkas ZIP');

Artisan::command('portal:impor-layanan {berkas} {--perbarui : Timpa tugas tim yang sudah ada}', function (string $berkas) {
    $r = \App\Support\Bundle\ServiceBundleImport::open($berkas)->run(null, (bool) $this->option('perbarui'));
    $this->info(count($r['services'])." layanan masuk sebagai draf; {$r['teams']} tim dan {$r['packages']} tugas tim baru.");
    foreach ($r['services'] as $s) {
        $this->line("- {$s['name']}".($s['issues'] ? ': '.implode(' ', $s['issues']) : ''));
    }
})->purpose('Impor layanan yang belum ada dari berkas ekspor, sebagai draf');

// Portal asli dimulai tanpa akun dan data contoh (docs/27).
Artisan::command('portal:pasang {email} {nama}', function (string $email, string $nama) {
    if (\App\Models\User::exists()) {
        $this->error('Portal ini sudah punya akun, jadi tidak diubah.');

        return 1;
    }
    \Illuminate\Support\Facades\Validator::validate(compact('email', 'nama'), ['email' => 'required|email|max:190', 'nama' => 'required|string|max:200']);
    $sandi = \Illuminate\Support\Str::password(16, symbols: false);
    \Illuminate\Support\Facades\DB::transaction(function () use ($email, $nama, $sandi) {
        (new \Database\Seeders\ReferenceSeeder)->run();
        \App\Models\Team::create(['code' => 'VER', 'name' => 'Tim Penerima dan Verifikasi Berkas', 'kind' => 'verifikasi', 'color' => 'violet', 'bidang' => 'SPBE']);
        \App\Models\User::create(['email' => $email, 'name' => $nama, 'role' => 'superadmin', 'password' => $sandi, 'email_verified_at' => now()]);
    });
    \Illuminate\Support\Facades\Cache::forget('feature_switches');
    $this->info("Portal siap. Masuk sebagai {$email} dengan kata sandi: {$sandi}");
    $this->line('Kata sandi ini hanya tampil sekali. Ganti setelah masuk.');
})->purpose('Siapkan portal kosong: data acuan, Tim Verifikasi, dan satu akun superadmin');

// Portal uji yang bisa dibuka orang lain tidak boleh memakai kata sandi contoh yang sama untuk semua akun (docs/27).
Artisan::command('portal:sandi-uji {berkas}', function (string $berkas) {
    if (! config('portal.trial')) {
        $this->error('Hanya untuk portal uji. Isi PORTAL_UJI=true di .env portal uji lebih dulu.');

        return 1;
    }
    $n = \App\Support\TrialAccounts::randomize($berkas);
    $this->info("{$n} akun contoh mendapat kata sandi baru dan dikeluarkan dari semua perangkat. Daftarnya: {$berkas}");
    $this->line('Berkas itu berisi kata sandi. Bagikan seperlunya, lalu hapus.');
})->purpose('Portal uji: acak kata sandi semua akun contoh dan simpan daftarnya');
