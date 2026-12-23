<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Item yang dipilih OPD pada permohonan, beserta keputusan tim (disetujui/ditolak). */
class RequestItem extends Model
{
    protected $guarded = [];

    protected $casts = ['data' => 'array', 'package_item_id' => 'integer'];

    public function packageItem()
    {
        return $this->belongsTo(PackageItem::class);
    }
}
