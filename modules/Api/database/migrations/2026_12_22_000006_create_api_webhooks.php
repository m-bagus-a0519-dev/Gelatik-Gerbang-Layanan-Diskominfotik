<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Antrean kabar ke bot beserta percobaan ulangnya (docs/21 §5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_webhooks', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id')->unique();
            $t->foreignId('api_key_id')->constrained()->cascadeOnDelete();
            $t->foreignId('service_request_id')->nullable();
            $t->string('event', 40);
            $t->json('payload');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable()->index();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_webhooks');
    }
};
