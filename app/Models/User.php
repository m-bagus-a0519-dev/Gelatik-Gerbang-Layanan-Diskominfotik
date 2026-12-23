<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\Role;
use App\Support\Devices;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun pribadi dengan satu jenis akun (App\Enums\Role). Pegawai dinas bekerja lewat keanggotaan tim
 * (App\Models\TeamMembership); operator OPD terikat ke satu OPD.
 */
class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        // Penunjukan Admin OPD berlaku untuk satu OPD: gugur bila akunnya pindah OPD atau bukan akun OPD lagi.
        static::updating(function (User $u) {
            if ($u->isDirty(['opd_id', 'role']) && ! $u->isDirty('is_opd_admin')) {
                $u->is_opd_admin = false;
            }
        });
        // Warisan gugur begitu akun dinonaktifkan atau bukan lagi admin website, dari jalur mana pun perubahannya.
        static::updated(function (User $u) {
            if ($u->wasChanged(['role', 'is_active']) && ($u->role !== Role::AdminWeb || ! $u->is_active)) {
                $u->capabilities()->delete();
                $u->unsetRelation('capabilities');
            }
            // Sandi berganti atau akun mati: semua perangkat keluar, kecuali yang sedang dipakai pemiliknya.
            if ($u->wasChanged('password') || ($u->wasChanged('is_active') && ! $u->is_active)) {
                Devices::revokeAll($u, $u->is_active && auth()->id() === $u->id && request()->hasSession() ? request()->session()->get('perangkat_id') : null);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'opd_id' => 'integer',
            'email_verified_at' => 'datetime',
            'is_opd_admin' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class);
    }

    /** Permohonan yang diajukan akun ini. */
    public function requests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    public function supervisionScopes(): HasMany
    {
        return $this->hasMany(SupervisionScope::class);
    }

    public function capabilities(): HasMany
    {
        return $this->hasMany(UserCapability::class);
    }

    /** Kewenangan pengelolaan (docs/19). Tidak dinamai can(): nama itu milik Laravel. */
    public function hasCapability(Capability $c): bool
    {
        return $this->is_active && match ($this->role) {
            Role::Superadmin => true,
            Role::AdminWeb => in_array($c, Capability::adminDefaults(), true) || $this->capabilities->contains('capability', $c),
            default => false,
        };
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    /** Keanggotaan (dimuat sekali per objek, karena dipanggil berkali-kali saat memeriksa hak akses). */
    private function cachedMemberships()
    {
        if (! $this->relationLoaded('memberships')) {
            $this->load('memberships.team');
        }

        return $this->memberships;
    }

    /** Baris lingkup pengawasan (dimuat sekali per objek). */
    private function cachedSupervisionScopes()
    {
        if (! $this->relationLoaded('supervisionScopes')) {
            $this->load('supervisionScopes.team');
        }

        return $this->supervisionScopes;
    }

    /** ID tim/sub-tim tempat ia anggota: tahap dan paket unit ini yang ia kerjakan. */
    public function workTeamIds(): array
    {
        return $this->is_active ? $this->cachedMemberships()->where('role', 'anggota')->pluck('team_id')->values()->all() : [];
    }

    /** ID tim yang ia koordinasikan beserta seluruh sub-timnya (hanya pemantauan & koordinasi). */
    public function coordinatedTeamIds(): array
    {
        if (! $this->is_active) {
            return [];
        }
        $ids = $this->cachedMemberships()->where('role', 'koordinator')->pluck('team_id')->all();

        return $ids ? array_values(array_unique(array_merge($ids, Team::whereIn('parent_id', $ids)->pluck('id')->all()))) : [];
    }

    /** ID tim yang pekerjaannya ia lihat dari keanggotaan: tempat ia anggota + yang ia koordinasikan. */
    public function teamScopeIds(): array
    {
        return array_values(array_unique(array_merge($this->workTeamIds(), $this->coordinatedTeamIds())));
    }

    /** Apakah pengawas (Pimpinan otomatis, atau Pegawai aktif yang punya lingkup pengawasan). */
    public function isSupervisor(): bool
    {
        if ($this->role === Role::Pimpinan) {
            return true;
        }

        return $this->role === Role::Pegawai && $this->is_active && $this->cachedSupervisionScopes()->isNotEmpty();
    }

    /** Mengawasi semua tim (Pimpinan atau Pegawai dengan all_teams = true). */
    public function hasAllTeamSupervision(): bool
    {
        if ($this->role === Role::Pimpinan) {
            return true;
        }

        return $this->role === Role::Pegawai && $this->is_active && $this->cachedSupervisionScopes()->contains('all_teams', true);
    }

    /** ID tim dalam lingkup pengawasan efektif (bidang terpilih + tim terpilih + seluruh sub-timnya; Pimpinan/all_teams = semua). */
    public function supervisedTeamIds(): array
    {
        if ($this->hasAllTeamSupervision()) {
            return Team::pluck('id')->all();
        }
        if ($this->role !== Role::Pegawai || ! $this->is_active) {
            return [];
        }
        $scopes = $this->cachedSupervisionScopes();
        if ($scopes->isEmpty()) {
            return [];
        }
        $bidangs = $scopes->pluck('bidang')->filter()->unique()->values()->all();
        $directTeamIds = $scopes->pluck('team_id')->filter()->unique()->values()->all();

        $rootIds = $bidangs ? Team::whereNull('parent_id')->whereIn('bidang', $bidangs)->pluck('id')->all() : [];
        $seedIds = array_values(array_unique(array_merge($rootIds, $directTeamIds)));
        if (! $seedIds) {
            return [];
        }
        $childIds = Team::whereIn('parent_id', $seedIds)->pluck('id')->all();

        return array_values(array_unique(array_merge($seedIds, $childIds)));
    }

    /** Gabungan ID tim yang boleh dilihat dari keanggotaan dan lingkup pengawasan. */
    public function visibleTeamIds(): array
    {
        return array_values(array_unique(array_merge($this->teamScopeIds(), $this->supervisedTeamIds())));
    }

    /** ID tim yang boleh ditegur/ditanyai oleh pegawai ini (koordinasi + lingkup pengawasan). */
    public function inquirableTeamIds(): array
    {
        if ($this->hasRole(Role::Pimpinan, Role::Superadmin) || $this->hasAllTeamSupervision()) {
            return Team::pluck('id')->all();
        }

        return array_values(array_unique(array_merge($this->coordinatedTeamIds(), $this->supervisedTeamIds())));
    }

    /** Label singkat lingkup pengawasan untuk tabel akun, audit, dan header pengawasan. */
    public function supervisionLabel(): string
    {
        if ($this->role === Role::Pimpinan) {
            return 'Semua tim';
        }
        $scopes = $this->cachedSupervisionScopes();
        if ($scopes->isEmpty()) {
            return '';
        }
        if ($scopes->contains('all_teams', true)) {
            return 'Semua tim';
        }
        $parts = [];
        foreach ($scopes->pluck('bidang')->filter()->unique()->sort() as $b) {
            $parts[] = "Bidang {$b}";
        }
        foreach ($scopes->filter(fn ($s) => $s->team_id && $s->team)->sortBy('team.name') as $s) {
            $parts[] = $s->team->name;
        }

        return implode(', ', $parts);
    }

    /** Anggota Tim Penerima dan Verifikasi Berkas. */
    public function isVerifier(): bool
    {
        $ver = Team::verification();

        return $ver && in_array($ver->id, $this->workTeamIds(), true);
    }

    /** Anggota setidaknya satu tim/sub-tim layanan (bukan Tim Verifikasi). */
    public function isServiceTeamMember(): bool
    {
        return $this->cachedMemberships()->where('role', 'anggota')->contains(fn ($m) => $m->team?->kind !== 'verifikasi');
    }

    public function isWorker(): bool
    {
        return $this->role === Role::Pegawai && $this->workTeamIds() !== [];
    }

    public function isCoordinator(): bool
    {
        return $this->role === Role::Pegawai && $this->cachedMemberships()->where('role', 'koordinator')->isNotEmpty();
    }

    /** Tim pertama tempat ia anggota (pengirim bawaan pemberitahuan, dsb.). */
    public function primaryTeam(): ?Team
    {
        return $this->cachedMemberships()->where('role', 'anggota')->sortBy('id')->first()?->team;
    }

    /** Label singkat keanggotaan untuk tampilan, mis. "Anggota Sub Tim Uji Beban; Koordinator Tim Infrastruktur". */
    public function membershipLabel(): string
    {
        return $this->cachedMemberships()->sortBy(fn ($m) => [$m->role === 'koordinator' ? 0 : 1, $m->id])
            ->map(fn ($m) => TeamMembership::ROLES[$m->role].' '.$m->team?->name)->implode('; ');
    }

    /** Keterangan singkat di riwayat: tim pertama untuk pegawai dinas, selain itu jenis akunnya. */
    public function unitLabel(): string
    {
        if ($this->role !== Role::Pegawai) {
            return $this->role->label();
        }
        $m = $this->cachedMemberships()->sortBy(fn ($m) => [$m->role === 'anggota' ? 0 : 1, $m->id])->first();

        return $m ? ($m->role === 'koordinator' ? 'Koordinator ' : '').$m->team?->name : $this->role->label();
    }

    /** Lupakan keanggotaan yang sudah dimuat (dipakai setelah keanggotaan diubah). */
    public function forgetMemberships(): void
    {
        $this->unsetRelation('memberships');
    }

    /** Lupakan lingkup pengawasan yang sudah dimuat (dipakai setelah lingkup diubah). */
    public function forgetSupervisionScopes(): void
    {
        $this->unsetRelation('supervisionScopes');
    }
}
