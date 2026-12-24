<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Layanan dinas; alurnya ada di versi aktif (ServiceVersion). */
class Service extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'active_version_id' => 'integer',
        'featured' => 'boolean',
        'featured_order' => 'integer',
        'is_fast' => 'boolean',
        'allow_letter' => 'boolean',
        'require_items' => 'boolean',
    ];

    /** Jalur bot (docs/20 §1): tidak lewat bot, terima berkas lalu wajib akun, atau bisa sampai selesai. */
    public const BOT_MODES = ['none', 'intake', 'full'];

    public function versions()
    {
        return $this->hasMany(ServiceVersion::class)->orderByDesc('number');
    }

    public function activeVersion()
    {
        return $this->belongsTo(ServiceVersion::class, 'active_version_id');
    }

    public function requests()
    {
        return $this->hasMany(ServiceRequest::class);
    }
}
