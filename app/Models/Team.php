<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tim atau sub-tim (satu tingkat). kind = verifikasi untuk Tim Penerima dan Verifikasi Berkas. */
class Team extends Model
{
    protected $guarded = [];

    protected $casts = ['parent_id' => 'integer', 'sk_date' => 'date'];

    public function parent()
    {
        return $this->belongsTo(Team::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Team::class, 'parent_id');
    }

    /**
     * Tim induk beserta semua sub-timnya (keluarga tim). Template dokumen boleh dipakai bersama dalam satu keluarga,
     * mis. template "Akses lingkungan uji" milik Sub Tim Uji Fungsi dipakai sub-tim uji lain.
     *
     * @return int[]
     */
    public function familyIds(): array
    {
        $root = $this->parent_id ?? $this->id;

        return array_merge([$root], Team::where('parent_id', $root)->pluck('id')->all());
    }

    public function packages()
    {
        return $this->hasMany(Package::class);
    }

    public function memberships()
    {
        return $this->hasMany(TeamMembership::class);
    }

    /** Semua orang di tim ini (anggota dan koordinator), dengan peran di pivot. */
    public function members()
    {
        return $this->belongsToMany(User::class, 'team_memberships')->withPivot(['id', 'role', 'is_package_manager'])->withTimestamps();
    }

    /** Anggota aktif yang mengerjakan tahap tim ini. Tim tanpa anggota aktif tidak bisa menerima tahap. */
    public function workers()
    {
        return $this->members()->wherePivot('role', 'anggota')->where('users.is_active', true);
    }

    public function isVerification(): bool
    {
        return $this->kind === 'verifikasi';
    }

    public static function verification(): self
    {
        return once(fn () => static::where('kind', 'verifikasi')->firstOrFail());
    }

    public function fullName(): string
    {
        return $this->parent ? $this->parent->name.' · '.$this->name : $this->name;
    }

    /** Bidang efektif: sub-tim selalu mewarisi bidang tim induknya. */
    public function effectiveBidang(): ?string
    {
        return $this->parent_id ? $this->parent?->bidang : $this->bidang;
    }
}
