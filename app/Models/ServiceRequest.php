<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\OpdAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu permohonan OPD atas satu versi layanan dinas.
 */
class ServiceRequest extends Model
{
    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime', 'completed_at' => 'datetime',
        'opd_id' => 'integer', 'user_id' => 'integer', 'service_id' => 'integer', 'service_version_id' => 'integer',
        'entered_by' => 'integer', 'api_key_id' => 'integer', 'letter_date' => 'date',
    ];

    /** Jalur masuk permohonan. */
    public const CHANNELS = ['account' => 'Akun OPD', 'letter' => 'Surat resmi', 'bot' => 'Bot atau aplikasi'];

    public const STATUS_LABELS = [
        'draft' => 'Draf',
        'verifikasi' => 'Verifikasi berkas',
        'perbaikan' => 'Perbaikan berkas',
        'diproses' => 'Diproses tim',
        'jeda' => 'Jeda: menunggu OPD melanjutkan',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
        'tidak_dilanjutkan' => 'Tidak dilanjutkan',
    ];

    /** tidak_dilanjutkan: fase sebelumnya selesai dengan hasil resmi, tetapi OPD tidak membuka fase berikutnya sampai batas waktu. */
    public const CLOSED = ['selesai', 'ditolak', 'dibatalkan', 'tidak_dilanjutkan'];

    public function service()
    {
        return $this->belongsTo(Service::class)->withTrashed(); // nama layanan terhapus tetap terbaca
    }

    public function version()
    {
        return $this->belongsTo(ServiceVersion::class, 'service_version_id');
    }

    public function opd()
    {
        return $this->belongsTo(Opd::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Petugas yang menginput permohonan dari surat resmi. */
    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** Kunci API yang mengirim permohonan ini (atau titipan asalnya). */
    public function apiKey()
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function link()
    {
        return $this->hasOne(RequestLink::class);
    }

    /** Nama pemohon: pemilik akun, atau kontak di surat bila tanpa akun. */
    public function applicantName(): string
    {
        return $this->user?->name ?? $this->contact_name ?? 'Tanpa nama';
    }

    public function phases()
    {
        return $this->hasMany(RequestPhase::class)->orderBy('position');
    }

    public function stages()
    {
        return $this->hasMany(RequestStage::class)->orderBy('id');
    }

    public function items()
    {
        return $this->hasMany(RequestItem::class);
    }

    public function cards()
    {
        return $this->hasMany(CardInstance::class)->orderBy('id');
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    public function results()
    {
        return $this->hasMany(Result::class)->latest();
    }

    public function outputs()
    {
        return $this->hasMany(StageOutput::class)->orderBy('id');
    }

    public function activities()
    {
        return $this->hasMany(Activity::class)->orderByDesc('id');
    }

    public function inquiries()
    {
        return $this->hasMany(Inquiry::class)->latest();
    }

    /**
     * Permohonan yang bolanya di OPD: berkas dikembalikan, masa jeda menunggu fase berikutnya dibuka, atau ada kartu
     * permintaan yang belum dijawab. Dipakai angka "Menunggu OPD" di beranda dan filternya di daftar permohonan.
     */
    public static function scopeWaitingOpd($q)
    {
        return $q->whereNotIn('status', self::CLOSED)->where(fn ($w) => $w->whereIn('status', ['perbaikan', 'jeda'])
            ->orWhereHas('cards', fn ($c) => $c->where('kind', 'request')->where('status', 'open')));
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED, true);
    }

    /**
     * Status untuk lencana (docs/28 B7): "menunggu_opd" bila semua langkah aktif menunggu OPD, supaya tidak terbaca "Diproses tim".
     * Butuh relasi stages yang sudah dimuat; status tersimpan tidak berubah.
     */
    public function displayStatus(): string
    {
        if (! in_array($this->status, ['verifikasi', 'diproses'], true) || ! $this->relationLoaded('stages')) {
            return $this->status;
        }
        $active = $this->stages->filter->isActive();

        return $active->isNotEmpty() && $active->every(fn ($s) => $s->status === 'waiting_opd') ? 'menunggu_opd' : $this->status;
    }

    public function statusLabel(): string
    {
        if ($this->displayStatus() === 'menunggu_opd') {
            return 'Menunggu OPD';
        }

        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Persentase tahap yang sudah selesai/dilewati. */
    public function progress(): int
    {
        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();
        $total = $stages->where('gap', false)->count();
        if ($this->status === 'selesai') {
            return 100;
        }
        // Tahap fase yang belum dibuka belum ada di tabel; perkirakan dari definisi.
        $defined = collect($this->version?->definition['phases'] ?? [])->sum(fn ($p) => count($p['stages'] ?? []) + 2);
        $total = max($total, $defined);
        $done = $stages->where('gap', false)->whereIn('status', ['done', 'skipped'])->count();

        return $total ? (int) round($done / $total * 100) : 0;
    }

    /** Permohonan yang boleh dilihat pengguna. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        // Pegawai: Tim Verifikasi atau pengawas semua tim melihat semua (non-draf);
        // pegawai lain melihat permohonan yang menyentuh tim kerja/koordinasi atau lingkup pengawasannya.
        return match (true) {
            $user->role === Role::Opd => OpdAccounts::scopeRequests($q, $user),
            $user->role === Role::Pegawai && ! $user->isVerifier() && ! $user->hasAllTeamSupervision() => $q->where('status', '!=', 'draft')
                ->whereHas('stages', function ($s) use ($user) {
                    $ids = $user->visibleTeamIds() ?: [0];
                    $s->whereIn('team_id', $ids)
                        // Sub-tim pemegang bagian ikut terlihat oleh anggota/pengawasnya.
                        ->orWhereHas('parts', fn ($p) => $p->whereIn('team_id', $ids));
                }),
            default => $q->where('status', '!=', 'draft'),
        };
    }
}
