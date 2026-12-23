<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('featured')->default(false)->after('is_active');
            $table->unsignedInteger('featured_order')->default(0)->after('featured');
            $table->boolean('is_fast')->default(false)->after('estimate_label');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['featured', 'featured_order', 'is_fast']);
        });
    }
};
