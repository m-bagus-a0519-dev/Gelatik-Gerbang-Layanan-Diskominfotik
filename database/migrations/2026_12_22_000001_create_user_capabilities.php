<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kewenangan tambahan per akun admin website (docs/19). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_capabilities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('capability', 60);
            $t->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'capability']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_capabilities');
    }
};
