<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Struktur data Gelatik (prototype 2).
 * Lihat docs/02-model-data.md untuk penjelasan setiap tabel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opds', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('short', 40)->nullable();
            $t->timestamps();
        });

        // Tim dan sub-tim (satu tingkat). kind: verifikasi | layanan
        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('teams')->nullOnDelete();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('kind', 20)->default('layanan');
            $t->text('description')->nullable();
            $t->string('color', 20)->default('sky');
            $t->timestamps();
        });

        // Paket layanan tim: apa yang bisa dikerjakan tim untuk OPD
        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('code', 60)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Item: pilihan OPD di dalam paket, masing-masing dengan form sendiri
        Schema::create('package_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('package_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->json('fields')->nullable();           // [{key,label,type,required,options[]}]
            $t->string('catalog_source', 30)->nullable(); // null | data_api (katalog Inventaris SPBE)
            $t->integer('position')->default(0);
            $t->timestamps();
        });

        // Template dokumen yang tinggal diisi OPD (berversi)
        Schema::create('document_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedInteger('version')->default(1);
            $t->string('path')->nullable();
            $t->string('original_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Kartu: titik interaksi dengan OPD. kind: request | info
        // show_when: submission | stage_start | manual | complete
        Schema::create('cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('package_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('kind', 20)->default('request');
            $t->string('show_when', 20)->default('stage_start');
            $t->json('components');                    // [{key,type:note|upload|choice,label,required,options[],template_id}]
            $t->integer('position')->default(0);
            $t->timestamps();
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('category', 60)->nullable();
            $t->string('icon', 40)->default('layers');
            $t->boolean('is_active')->default(true);
            $t->foreignId('active_version_id')->nullable();
            $t->timestamps();
        });

        // Definisi alur berversi. status: draft | published | archived
        Schema::create('service_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('status', 20)->default('draft');
            $t->json('definition');
            $t->json('layout')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['service_id', 'number']);
        });

        Schema::create('catalog_apps', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('opd_name')->nullable();
            $t->string('data_description')->nullable();
            $t->string('url')->nullable();
            $t->string('status', 40)->nullable();
            $t->timestamps();
        });

        // Permohonan. status: draft | verifikasi | perbaikan | diproses | jeda | selesai | ditolak | dibatalkan
        Schema::create('service_requests', function (Blueprint $t) {
            $t->id();
            $t->string('ticket_no', 30)->nullable()->unique();
            $t->foreignId('service_id')->constrained();
            $t->foreignId('service_version_id')->constrained();
            $t->foreignId('opd_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('title');
            $t->string('status', 20)->default('draft');
            $t->string('current_phase', 40)->nullable();
            $t->foreignId('catalog_app_id')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('request_phases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->string('phase_key', 40);
            $t->string('name');
            $t->unsignedInteger('position');
            $t->string('opened_by', 20);
            $t->string('status', 20)->default('pending'); // pending | waiting_opd | open | done | stopped
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('completed_at')->nullable();
        });

        // Tahap. type: verification | team | consolidation
        // status: waiting | ready | in_progress | waiting_opd | review | done | skipped | stopped
        Schema::create('request_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->string('phase_key', 40);
            $t->string('stage_key', 60);
            $t->string('type', 20);
            $t->string('name');
            $t->foreignId('team_id')->constrained();
            $t->foreignId('package_id')->nullable();
            $t->boolean('optional')->default(false);
            $t->boolean('selected')->nullable();
            $t->boolean('gap')->default(false);       // tahap di masa jeda antarfase
            $t->json('after')->nullable();
            $t->string('status', 20)->default('waiting');
            $t->string('notice')->nullable();          // pemberitahuan khusus, mis. berkas dikembalikan
            $t->text('handover_note')->nullable();
            $t->foreignId('review_by_stage_id')->nullable(); // diisi saat tahap ini sedang ditinjau ulang
            $t->text('review_note')->nullable();
            $t->string('status_before_review', 20)->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['service_request_id', 'stage_key']);
        });

        Schema::create('request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('package_item_id')->constrained();
            $t->string('stage_key', 60);
            $t->json('data')->nullable();
            $t->string('decision', 20)->nullable();    // approved | rejected
            $t->text('decision_note')->nullable();
            $t->timestamps();
        });

        Schema::create('card_instances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('request_stage_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('card_id')->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('kind', 20);
            $t->string('purpose', 20)->default('card'); // card | opening (membuka fase) | perbaikan | tanya_opd
            $t->json('components');
            $t->text('message')->nullable();           // pesan teknis dari tim ke OPD
            $t->string('info_status', 20)->nullable(); // berhasil | perubahan | masalah
            $t->string('status', 20)->default('open'); // open | responded | closed
            $t->json('responses')->nullable();
            $t->foreignId('responded_by')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
        });

        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('card_instance_id')->nullable();
            $t->string('component_key', 60)->nullable();
            $t->string('path');
            $t->string('original_name');
            $t->unsignedBigInteger('size')->default(0);
            $t->foreignId('uploaded_by');
            $t->timestamps();
        });

        Schema::create('results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->string('phase_key', 40);
            $t->string('title');
            $t->string('path')->nullable();
            $t->string('original_name')->nullable();
            $t->string('link')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('sent_by');
            $t->timestamps();
        });

        // Riwayat permohonan sekaligus jejak audit. internal=true tidak tampil ke OPD.
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable();
            $t->string('action', 40);
            $t->text('description');
            $t->boolean('internal')->default(false);
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // Pertanyaan/teguran pimpinan
        Schema::create('inquiries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('from_user_id');
            $t->foreignId('team_id')->nullable();
            $t->string('kind', 20)->default('pertanyaan'); // pertanyaan | teguran
            $t->text('message');
            $t->text('answer')->nullable();
            $t->foreignId('answered_by')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamps();
        });

        // Sakelar fitur. status: active | inactive | idea
        Schema::create('feature_switches', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('label');
            $t->text('description')->nullable();
            $t->string('status', 20)->default('inactive');
            $t->string('group', 40)->default('Umum');
            $t->timestamps();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'feature_switches', 'inquiries', 'activities', 'results', 'attachments', 'card_instances',
            'request_items', 'request_stages', 'request_phases', 'service_requests', 'catalog_apps', 'service_versions',
            'services', 'cards', 'document_templates', 'package_items', 'packages', 'teams', 'opds'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
