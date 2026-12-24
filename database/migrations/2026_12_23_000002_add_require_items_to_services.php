<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sakelar per layanan: pemohon wajib memilih minimal satu kebutuhan. Menyala untuk subdomain, karena tanpa kebutuhan namanya tidak diketahui. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', fn (Blueprint $t) => $t->boolean('require_items')->default(false));
        DB::table('services')->where('code', 'SUB')->update(['require_items' => true]);
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('require_items'));
    }
};
