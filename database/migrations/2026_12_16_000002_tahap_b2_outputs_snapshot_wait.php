<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap B2: masukan dan keluaran paket (serah terima antartim), lampiran teknis hasil resmi dan penerbitan ulang,
 * paket berversi dengan salinan paket di versi layanan terbit, waktu menunggu OPD per tahap, pengingat titik tunggu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->json('outputs')->nullable();   // [{key, label, required, official}] keluaran yang dilampirkan tim saat selesai
            $t->json('inputs')->nullable();    // ["kodepaket:kunci"] keluaran tim lain yang dibutuhkan paket ini
            $t->unsignedInteger('version')->default(1);
        });
        Schema::table('service_versions', function (Blueprint $t) {
            $t->json('package_snapshot')->nullable(); // salinan paket saat terbit: layanan terbit tidak berubah bila paket diubah
        });
        Schema::create('stage_outputs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('request_stage_id')->constrained()->cascadeOnDelete();
            $t->string('output_key', 60);
            $t->string('label');
            $t->boolean('official')->default(false); // lampiran hasil resmi (terbaca OPD setelah hasil resmi terbit)
            $t->string('path')->nullable();
            $t->string('original_name')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->string('link', 2000)->nullable();
            $t->foreignId('result_id')->nullable();
            $t->foreignId('uploaded_by');
            $t->timestamps();
        });
        Schema::table('results', function (Blueprint $t) {
            $t->foreignId('replaced_by')->nullable(); // penerbitan ulang: hasil lama diganti, alur tidak mundur
        });
        Schema::table('request_stages', function (Blueprint $t) {
            $t->timestamp('waiting_since')->nullable();             // mulai menunggu OPD (kartu permintaan terbuka)
            $t->unsignedInteger('opd_wait_seconds')->default(0);    // total waktu menunggu OPD, bukan waktu tim
        });
        Schema::table('request_phases', function (Blueprint $t) {
            $t->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('request_phases', fn (Blueprint $t) => $t->dropColumn('reminded_at'));
        Schema::table('request_stages', fn (Blueprint $t) => $t->dropColumn(['waiting_since', 'opd_wait_seconds']));
        Schema::table('results', fn (Blueprint $t) => $t->dropColumn('replaced_by'));
        Schema::dropIfExists('stage_outputs');
        Schema::table('service_versions', fn (Blueprint $t) => $t->dropColumn('package_snapshot'));
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn(['outputs', 'inputs', 'version']));
    }
};
