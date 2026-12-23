<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akses akun OPD (docs/18): Admin OPD, tanda terverifikasi, dan data pendaftar. Akun OPD yang sudah ada menjadi
 * terverifikasi dan Admin OPD agar tidak ada yang kehilangan akses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_opd_admin')->default(false);
            $t->timestamp('verified_at')->nullable();
            $t->string('verified_via', 20)->nullable(); // request | admin; kelak employee_data
            $t->string('nip', 18)->nullable()->index();
            $t->string('phone', 30)->nullable();
        });
        DB::table('users')->where('role', 'opd')->update([
            'is_opd_admin' => true, 'verified_at' => now(), 'verified_via' => 'admin',
            'email_verified_at' => DB::raw('coalesce(email_verified_at, created_at, CURRENT_TIMESTAMP)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['nip']);
            $t->dropColumn(['is_opd_admin', 'verified_at', 'verified_via', 'nip', 'phone']);
        });
    }
};
