<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Template dokumen tim yang diunduh OPD. Versi baru = baris baru; versi lama tetap untuk kartu lama. */
class DocumentTemplate extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'team_id' => 'integer', 'version' => 'integer'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
