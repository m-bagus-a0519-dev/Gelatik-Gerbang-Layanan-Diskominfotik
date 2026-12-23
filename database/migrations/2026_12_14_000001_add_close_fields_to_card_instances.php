<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kartu permintaan bisa ditutup tim tanpa jawaban OPD (mis. OPD tidak merespons, kartu salah kirim), dengan alasan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_instances', function (Blueprint $t) {
            $t->string('close_reason', 500)->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('card_instances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['close_reason', 'closed_at']);
        });
    }
};
