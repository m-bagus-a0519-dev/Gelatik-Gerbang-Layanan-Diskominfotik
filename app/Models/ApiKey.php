<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu kunci akses: modul "layanan" (bot, LLM, otomasi; docs/21), "agen" (MCP, mewakili satu akun; docs/23), atau
 * "aplikasi" (aplikasi HP dan lainnya, penggunanya login sendiri; docs/22).
 * Kunci asli hanya ditampilkan sekali saat dibuat; yang disimpan hash-nya.
 */
class ApiKey extends Model
{
    public const MODULES = ['layanan' => 'API Layanan', 'agen' => 'Akses Agen', 'aplikasi' => 'API Aplikasi'];

    /** Tingkat izin modul layanan. Tiap tingkat mencakup semua tingkat di bawahnya. */
    public const LEVELS = [
        1 => ['Melihat layanan', 'Daftar layanan, formulir, dan daftar OPD.'],
        2 => ['Mengirim permohonan', 'Mengirim permohonan atau titipan, termasuk berkasnya.'],
        3 => ['Memantau kirimannya sendiri', 'Status, permintaan data, dan tautan hasil untuk kiriman lewat kunci ini saja.'],
        4 => ['Melihat ringkasan semua permohonan', 'Status dan posisi langkah tanpa isian.'],
        5 => ['Membaca isi permohonan', 'Isi formulir, kontak pemohon, dan riwayat.'],
        6 => ['Membaca berkas, hasil, dan data rahasia', 'Data rahasia tetap tertutup setelah tim penerimanya selesai.'],
    ];

    /** Paket fitur kunci aplikasi (docs/22 §2). Paket membatasi aplikasinya; hak orangnya mengikuti akun yang login. */
    public const PACKAGES = [
        'penuh' => ['Penuh', 'Semua fitur web.'],
        'opd' => ['OPD', 'Katalog, pengajuan, permohonan, formulir susulan, dan pemberitahuan.'],
        'tim' => ['Tim', 'Antrean, tindakan langkah, laporan bagian, dan titipan berkas.'],
        'pemantauan' => ['Pemantauan', 'Beranda pimpinan, permohonan tertahan, pertanyaan dan teguran.'],
        'administrasi' => ['Administrasi', 'Penyusun layanan, tim, akun, dan pengaturan.'],
    ];

    protected $guarded = [];

    protected $hidden = ['key_hash', 'webhook_secret'];

    protected $casts = [
        'level' => 'integer', 'service_ids' => 'array', 'packages' => 'array', 'rate_per_minute' => 'integer', 'user_id' => 'integer', 'content_key_id' => 'integer',
        'webhook_secret' => 'encrypted', 'webhook_failed_at' => 'datetime', 'expires_at' => 'datetime', 'suspended_at' => 'datetime',
        'revoked_at' => 'datetime', 'last_used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function devices()
    {
        return $this->hasMany(UserDevice::class);
    }

    public function contentKey()
    {
        return $this->belongsTo(self::class, 'content_key_id');
    }

    /** Alasan kunci tidak bisa dipakai, atau null bila aktif. */
    public function blockedReason(): ?string
    {
        return match (true) {
            $this->revoked_at !== null => 'Kunci sudah dicabut.',
            $this->suspended_at !== null => 'Kunci sedang ditangguhkan.',
            $this->expires_at !== null && $this->expires_at->isPast() => 'Masa berlaku kunci sudah habis.',
            $this->module === 'agen' && ! $this->user?->is_active => 'Akun yang diwakili kunci ini tidak aktif.',
            default => null,
        };
    }

    /** Layanan yang boleh disentuh kunci ini: dibuka admin website untuk bot, dan termasuk pembatasan kunci bila ada. */
    public function services(): Builder
    {
        return Service::where('is_active', true)->whereNotNull('active_version_id')->where('bot_mode', '!=', 'none')
            ->when($this->service_ids !== null, fn ($q) => $q->whereIn('id', $this->service_ids ?: [0]));
    }

    /** Permohonan yang boleh dibaca di tingkat 4–6: layanan "sampai selesai", termasuk yang diajukan lewat akun. */
    public function readableRequests(): Builder
    {
        return ServiceRequest::where('status', '!=', 'draft')->whereIn('service_id', $this->services()->where('bot_mode', 'full')->select('id'));
    }
}
