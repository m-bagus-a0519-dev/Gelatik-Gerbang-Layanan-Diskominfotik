<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemberitahuan kegiatan atas inisiatif dinas (mis. pemindaian keamanan, pemeliharaan server) kepada satu atau
 * beberapa OPD. Bukan permohonan: tidak ada alur, hanya kabar dan konfirmasi "sudah diterima" per OPD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->constrained('users');
            $t->string('kind', 30);
            $t->string('title', 200);
            $t->text('body');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('needs_ack')->default(false);
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('announcement_opd', function (Blueprint $t) {
            $t->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('opd_id')->constrained()->cascadeOnDelete();
            $t->timestamp('acknowledged_at')->nullable();
            $t->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $t->primary(['announcement_id', 'opd_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_opd');
        Schema::dropIfExists('announcements');
    }
};
