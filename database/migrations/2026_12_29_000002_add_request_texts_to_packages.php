<?php

use App\Workflow\TeamTaskRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tugas tim memakai dua tulisan biasa (docs/28 R0): detail permintaan dan syarat. Daftar kebutuhan lama disalin ke sana. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $t) {
            $t->text('request_detail')->nullable();
            $t->text('requirements')->nullable();
        });
        foreach (DB::table('packages')->whereNotNull('needs')->get(['id', 'needs']) as $p) {
            DB::table('packages')->where('id', $p->id)->update(TeamTaskRules::textsFrom(json_decode($p->needs, true) ?: []));
        }
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn(['request_detail', 'requirements']));
    }
};
