<?php

use App\Modules\ModuleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Perangkat yang masuk, langganan notifikasi perangkat (docs/14 §4 dan §7), kunci aplikasi (docs/22), dan batas tertahan per layanan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('api_key_id')->nullable()->constrained()->cascadeOnDelete(); // kosong = aplikasi web terpasang
            $t->string('name', 120);
            $t->string('app_version', 30)->nullable();
            $t->string('token_hash', 64)->unique(); // cookie perangkat (web) atau token penyegar (aplikasi)
            $t->string('access_hash', 64)->nullable()->unique();
            $t->timestamp('access_expires_at')->nullable();
            $t->boolean('needs_password')->default(false);
            $t->timestamp('last_seen_at');
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_device_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('platform', 10); // web, android, ios
            $t->text('endpoint'); // alamat push peramban, atau token FCM
            $t->string('endpoint_hash', 64)->unique();
            $t->string('p256dh', 120)->nullable();
            $t->string('auth', 60)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::table('api_keys', function (Blueprint $t) {
            $t->json('packages')->nullable();
            $t->string('min_version', 20)->nullable();
        });
        Schema::table('services', fn (Blueprint $t) => $t->unsignedSmallInteger('stall_days')->nullable());
        Schema::table('request_stages', fn (Blueprint $t) => $t->timestamp('stall_notified_at')->nullable());
        // "Ingat saya" lama berlaku bertahun-tahun di semua peramban; kini hanya perangkat terpasang, 30 hari (docs/14 §7).
        DB::table('users')->update(['remember_token' => null]);
        if (DB::table('feature_switches')->exists()) {
            foreach (ModuleRegistry::switches() as [$key, $label, $desc, $status, $group]) {
                DB::table('feature_switches')->insertOrIgnore(['key' => $key, 'label' => $label, 'description' => $desc, 'status' => $status, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
            }
            Cache::forget('feature_switches');
        }
    }

    public function down(): void
    {
        Schema::table('request_stages', fn (Blueprint $t) => $t->dropColumn('stall_notified_at'));
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('stall_days'));
        Schema::table('api_keys', fn (Blueprint $t) => $t->dropColumn(['packages', 'min_version']));
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('user_devices');
    }
};
