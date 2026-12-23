<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lingkup pengawasan tambahan untuk akun Pegawai: per bidang, per tim (beserta sub-timnya), atau semua tim.
 * Memberi hak melihat dan menegur tanpa memberi hak mengerjakan tahap atau mengelola portal.
 */
class SupervisionScope extends Model
{
    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'team_id' => 'integer',
        'all_teams' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
