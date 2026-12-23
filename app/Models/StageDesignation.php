<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Penunjukan seseorang oleh koordinator untuk satu tahap atau satu bagian. Penanda, bukan kunci: anggota lain tetap boleh bertindak. */
class StageDesignation extends Model
{
    protected $guarded = [];

    protected $casts = ['request_stage_id' => 'integer', 'stage_part_id' => 'integer', 'user_id' => 'integer', 'designated_by' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
