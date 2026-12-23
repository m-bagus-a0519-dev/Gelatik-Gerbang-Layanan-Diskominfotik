<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Item pilihan OPD dalam paket tim, dengan isian sendiri (fields) dan sumber katalog opsional. */
class PackageItem extends Model
{
    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'package_id' => 'integer'];

    public function package()
    {
        return $this->belongsTo(Package::class);
    }
}
