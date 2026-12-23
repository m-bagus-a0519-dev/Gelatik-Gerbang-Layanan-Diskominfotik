<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks komposit untuk kueri beranda, antrean tim, kartu terbuka, dan riwayat permohonan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $t) {
            $t->index(['status', 'updated_at'], 'idx_sr_status_updated');
            $t->index(['opd_id', 'status'], 'idx_sr_opd_status');
        });
        Schema::table('request_stages', function (Blueprint $t) {
            $t->index(['team_id', 'status'], 'idx_rs_team_status');
            $t->index(['service_request_id', 'phase_key', 'status'], 'idx_rs_req_phase_status');
        });
        Schema::table('card_instances', function (Blueprint $t) {
            $t->index(['service_request_id', 'kind', 'status'], 'idx_ci_req_kind_status');
            $t->index(['request_stage_id', 'kind', 'status'], 'idx_ci_stage_kind_status');
        });
        Schema::table('activities', function (Blueprint $t) {
            $t->index(['service_request_id', 'internal', 'created_at'], 'idx_act_req_int_created');
        });
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $t) => $t->dropIndex('idx_act_req_int_created'));
        Schema::table('card_instances', function (Blueprint $t) {
            $t->dropIndex('idx_ci_stage_kind_status');
            $t->dropIndex('idx_ci_req_kind_status');
        });
        Schema::table('request_stages', function (Blueprint $t) {
            $t->dropIndex('idx_rs_req_phase_status');
            $t->dropIndex('idx_rs_team_status');
        });
        Schema::table('service_requests', function (Blueprint $t) {
            $t->dropIndex('idx_sr_opd_status');
            $t->dropIndex('idx_sr_status_updated');
        });
    }
};
