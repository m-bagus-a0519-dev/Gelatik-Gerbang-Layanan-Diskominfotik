<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu bagian dari tugas tim yang dibagi ke sub-tim, untuk satu permohonan (disalin dari paket saat tahap dimulai).
 * Selesai bila hasil kerjanya terkirim; boleh dilewati koordinator dengan alasan.
 */
class StagePart extends Model
{
    protected $guarded = [];

    protected $casts = ['output_keys' => 'array', 'draft' => 'array', 'request_stage_id' => 'integer', 'team_id' => 'integer', 'completed_by' => 'integer', 'completed_at' => 'datetime'];

    public function stage()
    {
        return $this->belongsTo(RequestStage::class, 'request_stage_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function completer()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function designations()
    {
        return $this->hasMany(StageDesignation::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
