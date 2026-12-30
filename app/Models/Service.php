<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Layanan dinas; alurnya ada di versi aktif (ServiceVersion). */
class Service extends Model
{
    use SoftDeletes; // dihapus = pindah ke "Layanan terhapus" (docs/28 R1a); permohonannya tetap berjalan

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

    public function intakes()
    {
        return $this->hasMany(Intake::class);
    }

    /** Pesan bagi yang sedang mengisi formulir saat layanannya ditutup; null bila masih dibuka. */
    public function closedMessage(): ?string
    {
        return $this->is_active && $this->active_version_id && ! $this->trashed() ? null
            : "Layanan \"{$this->name}\" sudah tidak dibuka. Pilih layanan lain di katalog atau hubungi Tim Verifikasi.";
    }
}
