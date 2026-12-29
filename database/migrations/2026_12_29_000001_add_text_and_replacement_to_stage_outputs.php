<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Serah terima antartim (docs/28 R4): kiriman boleh berupa tulisan, dan kiriman lama tetap tersimpan saat diganti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_outputs', function (Blueprint $t) {
            $t->text('text')->nullable(); // tulisan antartim, tidak pernah tampil ke OPD
            $t->timestamp('replaced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stage_outputs', fn (Blueprint $t) => $t->dropColumn(['text', 'replaced_at']));
    }
};
