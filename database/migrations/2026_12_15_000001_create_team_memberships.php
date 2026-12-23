<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap A: akun per orang dengan keanggotaan banyak tim.
 *
 * - team_memberships: satu baris per (orang, tim/sub-tim) dengan peran "anggota" (mengerjakan tahap dan paket unitnya)
 *   atau "koordinator" (memantau tim beserta sub-timnya). Satu orang bisa anggota di satu tim dan koordinator di tim lain.
 * - Jenis akun disederhanakan menjadi lima: opd, pegawai (pegawai dinas), pimpinan, admin_web, superadmin.
 *   Peran lama verifikator/admin_tim/koordinator menjadi "pegawai" + keanggotaan; users.team_id dihapus.
 * - teams.sk_number/sk_date: dasar SK susunan anggota tim.
 * - request_stages.assignee_id: penanggung jawab tahap (yang menekan "Mulai kerjakan", bisa dialihkan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20)->default('anggota'); // anggota | koordinator
            $t->boolean('is_package_manager')->default(false);
            $t->timestamps();
            $t->unique(['user_id', 'team_id']);
        });

        Schema::table('teams', function (Blueprint $t) {
            $t->string('sk_number', 120)->nullable();
            $t->date('sk_date')->nullable();
        });

        Schema::table('request_stages', function (Blueprint $t) {
            $t->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
        });

        // Pindahkan akun lama ke keanggotaan.
        foreach (DB::table('users')->whereIn('role', ['verifikator', 'admin_tim', 'koordinator'])->get() as $u) {
            if ($u->team_id) {
                DB::table('team_memberships')->insert([
                    'user_id' => $u->id, 'team_id' => $u->team_id, 'role' => $u->role === 'koordinator' ? 'koordinator' : 'anggota',
                    'is_package_manager' => false, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('users')->where('id', $u->id)->update(['role' => 'pegawai']);
        }

        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('team_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('team_id')->nullable();
        });
        foreach (DB::table('team_memberships')->orderBy('id')->get()->unique('user_id') as $m) {
            $isVer = DB::table('teams')->where('id', $m->team_id)->value('kind') === 'verifikasi';
            DB::table('users')->where('id', $m->user_id)->update([
                'team_id' => $m->team_id, 'role' => $m->role === 'koordinator' ? 'koordinator' : ($isVer ? 'verifikator' : 'admin_tim'),
            ]);
        }
        Schema::table('request_stages', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignee_id');
        });
        Schema::table('teams', function (Blueprint $t) {
            $t->dropColumn(['sk_number', 'sk_date']);
        });
        Schema::dropIfExists('team_memberships');
    }
};
