<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paket layanan milik satu tim: berisi item pilihan OPD dan kartu interaksi. */
class Package extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'team_id' => 'integer', 'outputs' => 'array', 'inputs' => 'array', 'needs' => 'array', 'parts' => 'array', 'version' => 'integer'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function items()
    {
        return $this->hasMany(PackageItem::class)->orderBy('position');
    }

    public function cards()
    {
        return $this->hasMany(Card::class)->orderBy('position');
    }
}
