<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('bidang', 60)->nullable()->after('kind')->index();
        });

        Schema::create('supervision_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bidang', 60)->nullable()->index();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('all_teams')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supervision_scopes');
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('bidang');
        });
    }
};
