<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Sakelar pendaftaran mandiri untuk basis data yang sudah terisi (pemasangan baru mendapatkannya dari seeder). Bawaan mati. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('feature_switches')->exists()) {
            DB::table('feature_switches')->insertOrIgnore([
                'key' => 'pendaftaran_mandiri', 'label' => 'Pendaftaran mandiri akun OPD', 'group' => 'Akun', 'status' => 'inactive',
                'description' => 'Pengguna OPD bisa mendaftar sendiri dari halaman depan. Butuh konfigurasi email. Mematikannya hanya menutup pendaftar baru.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Cache::forget('feature_switches');
        }
    }

    public function down(): void
    {
        DB::table('feature_switches')->where('key', 'pendaftaran_mandiri')->delete();
        Cache::forget('feature_switches');
    }
};
