<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\Role;
use App\Support\Branding;
use App\Support\OpdAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pemberitahuan kegiatan atas inisiatif dinas ke OPD. Lihat migrasi announcements. */
class Announcement extends Model
{
    public const KINDS = [
        'pemeriksaan' => 'Pemeriksaan atau pemindaian',
        'pemeliharaan' => 'Pemeliharaan atau gangguan terjadwal',
        'tindak_lanjut' => 'Perlu tindak lanjut OPD',
        'informasi' => 'Informasi',
    ];

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date', 'ends_on' => 'date', 'needs_ack' => 'boolean', 'cancelled_at' => 'datetime', 'team_id' => 'integer',
    ];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function opds()
    {
        return $this->belongsToMany(Opd::class)->withPivot(['acknowledged_at', 'acknowledged_by']);
    }

    /** OPD hanya melihat pemberitahuan untuk OPD-nya (Admin OPD dan akun terverifikasi); peran internal melihat semua (agar kegiatan tidak tumpang tindih). */
    public function scopeVisibleTo(Builder $q, User $u): Builder
    {
        return $u->role === Role::Opd
            ? $q->whereHas('opds', fn ($o) => $o->where('opds.id', OpdAccounts::readsAnnouncements($u) ? $u->opd_id : 0))
            : $q;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Nama pengirim yang tampil ke OPD: tim pengirim, atau Diskominfotik untuk admin website/superadmin. */
    public function senderLabel(): string
    {
        return $this->team?->name ?? Branding::get('institution');
    }

    public static function canSend(User $u): bool
    {
        return $u->is_active && ($u->hasCapability(Capability::Announcements) || $u->teamScopeIds() !== []);
    }

    /** Pembatalan: pembuatnya, anggota tim pengirim, atau superadmin. */
    public function canCancel(User $u): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        return $u->isSuperadmin() || $u->id === $this->created_by || ($this->team_id && in_array($this->team_id, $u->teamScopeIds(), true));
    }
}
