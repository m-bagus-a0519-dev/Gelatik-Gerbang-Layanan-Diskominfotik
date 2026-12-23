<?php

use App\Modules\ModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kunci akses (API Layanan dan Agen), catatan panggilan, titipan berkas dari bot, dan jalur bot per layanan (docs/21, docs/23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->string('module', 20)->index(); // layanan | agen
            $t->string('name', 100);
            $t->string('owner', 150)->nullable();
            $t->string('prefix', 30);
            $t->string('key_hash', 64)->unique();
            $t->unsignedTinyInteger('level')->default(1);
            $t->json('service_ids')->nullable(); // null = semua layanan yang dibuka untuk bot
            $t->unsignedInteger('rate_per_minute')->default(60);
            $t->foreignId('user_id')->nullable(); // agen: akun yang diwakili
            $t->foreignId('content_key_id')->nullable(); // agen: kunci API Layanan untuk membaca isi
            $t->string('webhook_url', 500)->nullable();
            $t->text('webhook_secret')->nullable();
            $t->string('webhook_error', 300)->nullable();
            $t->timestamp('webhook_failed_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('suspended_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('api_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_key_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->string('module', 20);
            $t->string('action', 100);
            $t->foreignId('service_request_id')->nullable();
            $t->unsignedTinyInteger('level')->nullable();
            $t->unsignedSmallInteger('status')->default(200);
            $t->timestamp('created_at')->nullable()->index();
        });
        Schema::create('intakes', function (Blueprint $t) {
            $t->id();
            $t->string('ticket_no', 30)->unique();
            $t->foreignId('service_id')->constrained();
            $t->foreignId('opd_id')->constrained();
            $t->foreignId('api_key_id');
            $t->string('external_ref', 190);
            $t->string('contact_ref', 190);
            $t->string('name', 150);
            $t->string('email', 150)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('title', 200)->nullable();
            $t->json('responses')->nullable();
            $t->json('items')->nullable();
            $t->json('files')->nullable();
            $t->string('status', 20)->default('baru')->index();
            $t->string('close_reason', 500)->nullable();
            $t->foreignId('user_id')->nullable();
            $t->foreignId('handled_by')->nullable();
            $t->foreignId('service_request_id')->nullable();
            $t->timestamp('contacted_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
            $t->unique(['api_key_id', 'external_ref']);
        });
        Schema::table('services', fn (Blueprint $t) => $t->string('bot_mode', 10)->default('none'));
        Schema::table('service_requests', function (Blueprint $t) {
            $t->foreignId('api_key_id')->nullable();
            $t->string('external_ref', 190)->nullable();
            $t->string('contact_ref', 190)->nullable();
            $t->unique(['api_key_id', 'external_ref']);
        });
        // Sakelar modul untuk basis data yang sudah terisi; pemasangan baru mendapatkannya dari seeder. Bawaan mati.
        if (DB::table('feature_switches')->exists()) {
            foreach (ModuleRegistry::switches() as [$key, $label, $desc, $status, $group]) {
                DB::table('feature_switches')->insertOrIgnore(['key' => $key, 'label' => $label, 'description' => $desc, 'status' => $status, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
            }
            Cache::forget('feature_switches');
        }
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $t) {
            $t->dropUnique(['api_key_id', 'external_ref']);
            $t->dropColumn(['api_key_id', 'external_ref', 'contact_ref']);
        });
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('bot_mode'));
        Schema::dropIfExists('intakes');
        Schema::dropIfExists('api_calls');
        Schema::dropIfExists('api_keys');
    }
};
