<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Keadaan satu tahap pada satu permohonan. Status hanya diubah lewat WorkflowEngine. */
class RequestStage extends Model
{
    protected $guarded = [];

    protected $casts = [
        'after' => 'array', 'optional' => 'boolean', 'selected' => 'boolean', 'gap' => 'boolean',
        'started_at' => 'datetime', 'completed_at' => 'datetime', 'waiting_since' => 'datetime', 'opd_wait_seconds' => 'integer',
        'team_id' => 'integer', 'package_id' => 'integer', 'service_request_id' => 'integer', 'review_by_stage_id' => 'integer',
        'assignee_id' => 'integer', 'draft' => 'array',
    ];

    public const ACTIVE = ['ready', 'in_progress', 'waiting_opd', 'review'];

    public const FINISHED = ['done', 'skipped', 'stopped'];

    /** Sama dengan stageStatus di resources/js/lib/utils.ts; dipakai ekspor dokumen. */
    public const STATUS_LABELS = [
        'waiting' => 'Menunggu', 'ready' => 'Siap dikerjakan', 'in_progress' => 'Dikerjakan', 'waiting_opd' => 'Menunggu OPD',
        'review' => 'Ditinjau ulang', 'done' => 'Selesai', 'skipped' => 'Dilewati', 'stopped' => 'Dihentikan',
    ];

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }

    /** Penanggung jawab tahap: anggota yang menekan "Mulai kerjakan", atau yang dialihkan kepadanya. */
    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function cards()
    {
        return $this->hasMany(CardInstance::class);
    }

    public function parts()
    {
        return $this->hasMany(StagePart::class)->orderBy('id');
    }

    public function designations()
    {
        return $this->hasMany(StageDesignation::class);
    }

    /** Tugas tim ini dibagi ke sub-tim (bagian disalin saat tahap dimulai). */
    public function hasParts(): bool
    {
        return $this->parts()->exists();
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }
}
