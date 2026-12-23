<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kartu layanan (Tahap B): salinan kartu milik versi layanan ditandai purpose "service" dan kunci kartunya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_instances', function (Blueprint $t) {
            $t->string('service_card_key', 60)->nullable()->after('card_id');
        });
    }

    public function down(): void
    {
        Schema::table('card_instances', function (Blueprint $t) {
            $t->dropColumn('service_card_key');
        });
    }
};
