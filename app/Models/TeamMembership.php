<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Keanggotaan satu orang di satu tim atau sub-tim.
 * - anggota: mengerjakan tahap unitnya dan (bersama anggota lain, setara) mengelola paket unitnya;
 * - koordinator: memantau tim beserta sub-timnya; tidak mengerjakan tahap dan tidak mengelola kartu.
 * is_package_manager: bila ada anggota yang ditunjuk koordinator sebagai pengelola paket, hanya merekalah yang
 * mengubah paket unit itu; bila tidak ada yang ditunjuk, semua anggota boleh.
 */
class TeamMembership extends Model
{
    public const ROLES = ['anggota' => 'Anggota', 'koordinator' => 'Koordinator'];

    protected $guarded = [];

    protected $casts = ['is_package_manager' => 'boolean', 'user_id' => 'integer', 'team_id' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
