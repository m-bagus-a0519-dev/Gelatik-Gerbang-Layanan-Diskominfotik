<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jalur surat resmi: permohonan tanpa akun pemohon, tautan status/hasil, dan pesan hasil untuk pemohon (docs/20). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', fn (Blueprint $t) => $t->boolean('allow_letter')->default(false));
        Schema::table('service_requests', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->nullable()->change();
            $t->string('channel', 20)->default('account')->index();
            $t->foreignId('entered_by')->nullable();
            $t->string('contact_name', 150)->nullable();
            $t->string('contact_email', 150)->nullable();
            $t->string('contact_phone', 30)->nullable();
            $t->string('letter_number', 100)->nullable();
            $t->date('letter_date')->nullable();
            $t->string('letter_path')->nullable();
            $t->string('letter_name')->nullable();
            $t->string('signatory', 150)->nullable();
        });
        Schema::table('results', fn (Blueprint $t) => $t->text('message')->nullable());
        Schema::create('request_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->text('token');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    /** user_id dibiarkan boleh kosong: mengembalikannya akan gagal bila sudah ada permohonan surat. */
    public function down(): void
    {
        Schema::dropIfExists('request_links');
        Schema::table('results', fn (Blueprint $t) => $t->dropColumn('message'));
        Schema::table('service_requests', function (Blueprint $t) {
            $t->dropIndex(['channel']);
            $t->dropColumn(['channel', 'entered_by', 'contact_name', 'contact_email', 'contact_phone', 'letter_number', 'letter_date', 'letter_path', 'letter_name', 'signatory']);
        });
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('allow_letter'));
    }
};
