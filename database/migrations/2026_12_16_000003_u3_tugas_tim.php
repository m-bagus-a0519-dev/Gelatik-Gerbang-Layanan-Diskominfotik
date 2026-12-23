<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U3 tugas tim: kebutuhan tugas (needs) dan bagian sub-tim (parts) di paket; bagian per permohonan (stage_parts);
 * penunjukan banyak orang (stage_designations, penanda bukan kunci); draf formulir hasil kerja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->json('needs')->nullable();   // [{key, label, from?: "kodepaket:kunci"}] data yang dibutuhkan; `from` = hasil kerja tim lain yang dipilih
            $t->json('parts')->nullable();   // [{key, name, team_id, outputs: [kunci hasil kerja]}] bagian yang dibagi ke sub-tim
        });
        Schema::table('request_stages', function (Blueprint $t) {
            $t->json('draft')->nullable();   // draf formulir hasil kerja tahap tanpa bagian (catatan, pesan, tautan)
        });
        Schema::create('stage_parts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_stage_id')->constrained()->cascadeOnDelete();
            $t->string('part_key', 60);
            $t->string('name');
            $t->foreignId('team_id')->constrained();           // sub-tim pemegang bagian
            $t->json('output_keys')->nullable();               // hasil kerja yang dihasilkan bagian ini
            $t->string('status', 20)->default('pending');      // pending | done | skipped
            $t->json('draft')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('completed_by')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('skip_reason')->nullable();
            $t->timestamps();
            $t->unique(['request_stage_id', 'part_key']);
        });
        Schema::create('stage_designations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_stage_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stage_part_id')->nullable()->constrained()->cascadeOnDelete(); // kosong = ditunjuk untuk seluruh tahap
            $t->foreignId('user_id')->constrained();
            $t->foreignId('designated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_designations');
        Schema::dropIfExists('stage_parts');
        Schema::table('request_stages', fn (Blueprint $t) => $t->dropColumn('draft'));
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn(['needs', 'parts']));
    }
};
