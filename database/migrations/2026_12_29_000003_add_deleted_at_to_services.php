<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Layanan yang dihapus pindah ke "Layanan terhapus" dan bisa dipulihkan (docs/28 R1a). Permohonannya tetap utuh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', fn (Blueprint $t) => $t->softDeletes());
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $t) => $t->dropSoftDeletes());
    }
};
