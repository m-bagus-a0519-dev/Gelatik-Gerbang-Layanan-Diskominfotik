<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Titipan berkas dari bot untuk layanan yang butuh akun (docs/20 §5). Belum menjadi permohonan sampai Tim Verifikasi
 * menautkannya ke satu akun dan pemilik akun itu mengirim formulirnya.
 */
class Intake extends Model
{
    public const STATUS = ['baru' => 'Baru', 'dihubungi' => 'Sudah dihubungi', 'dilanjutkan' => 'Dilanjutkan', 'ditutup' => 'Ditutup'];

    /** Masih perlu ditangani Tim Verifikasi. */
    public const OPEN = ['baru', 'dihubungi'];

    protected $guarded = [];

    protected $casts = [
        'responses' => 'array', 'items' => 'array', 'files' => 'array', 'contacted_at' => 'datetime', 'reminded_at' => 'datetime',
        'service_id' => 'integer', 'opd_id' => 'integer', 'api_key_id' => 'integer', 'user_id' => 'integer', 'service_request_id' => 'integer',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class)->withTrashed(); // nama layanan terhapus tetap terbaca
    }

    public function opd()
    {
        return $this->belongsTo(Opd::class);
    }

    public function key()
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function request()
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
