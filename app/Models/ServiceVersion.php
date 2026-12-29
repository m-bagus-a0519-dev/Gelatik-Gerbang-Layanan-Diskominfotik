<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu versi definisi alur layanan dinas (draft/published/archived) beserta posisi diagramnya. */
class ServiceVersion extends Model
{
    protected $guarded = [];

    protected $casts = ['definition' => 'array', 'layout' => 'array', 'package_snapshot' => 'array', 'published_at' => 'datetime', 'service_id' => 'integer', 'number' => 'integer'];

    public function service()
    {
        return $this->belongsTo(Service::class)->withTrashed(); // nama layanan terhapus tetap terbaca
    }
}
