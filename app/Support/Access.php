<?php

namespace App\Support;

use App\Enums\Capability;
use App\Enums\Role;
use App\Modules\Menu;
use App\Models\FeatureSwitch;
use App\Models\Intake;
use App\Models\Package;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\TeamMembership;
use App\Models\User;

/**
 * Aturan hak akses di satu tempat. Dipakai controller dan presenter.
 * Superadmin bisa bertindak atas semua tahap internal (intervensi), tetapi tidak sebagai OPD.
 */
class Access
{
    public static function canView(User $u, ServiceRequest $r): bool
    {
        return ServiceRequest::visibleTo($u)->whereKey($r->id)->exists();
    }

    public static function canActOnStage(User $u, RequestStage $s): bool
    {
        // Langkah cabang OPD hanya diselesaikan oleh OPD pemohon lewat formulirnya (docs/09 poin 1).
        if ($s->type === 'opd') {
            return false;
        }
        if ($u->isSuperadmin()) {
            return true;
        }
        if (in_array($s->type, ['verification', 'consolidation'], true)) {
            return $u->isVerifier();
        }

        // Hanya anggota unit tahap itu; koordinator memantau, tidak mengerjakan. Tugas yang dibagi ke sub-tim juga
        // dikerjakan anggota sub-timnya (penunjukan penanda, bukan kunci).
        $work = $u->workTeamIds();
        if (in_array($s->team_id, $work, true)) {
            return true;
        }

        return $work !== [] && $s->parts()->whereIn('team_id', $work)->exists();
    }

    /** Menunjuk orang dan melewati bagian: koordinator tim tahap (atau tim induknya); superadmin mewakili. */
    public static function canCoordinateStage(User $u, RequestStage $s): bool
    {
        return $s->type === 'team' && ($u->isSuperadmin() || in_array($s->team_id, $u->coordinatedTeamIds(), true));
    }

    public static function isOpdOf(User $u, ServiceRequest $r): bool
    {
        return OpdAccounts::handles($u, $r);
    }

    /**
     * Menegur/bertanya ke tim: Pimpinan dan Superadmin ke semua tim; pegawai hanya ke tim dalam lingkup pengawasan
     * atau tim yang ia koordinasikan. Tanpa target = cek apakah punya hak menegur secara umum.
     */
    public static function canInquire(User $u, ServiceRequest|int|null $target = null): bool
    {
        if ($u->hasRole(Role::Pimpinan, Role::Superadmin)) {
            return true;
        }
        if ($u->role !== Role::Pegawai || ! $u->is_active) {
            return false;
        }
        if ($target === null) {
            return $u->isCoordinator() || $u->isSupervisor();
        }
        if ($u->hasAllTeamSupervision()) {
            return true;
        }
        $allowed = $u->inquirableTeamIds();
        if (! $allowed) {
            return false;
        }
        if (is_int($target)) {
            return in_array($target, $allowed, true);
        }

        $stageTeamIds = $target->relationLoaded('stages')
            ? $target->stages->pluck('team_id')->unique()->all()
            : $target->stages()->reorder()->distinct()->pluck('team_id')->all();

        return array_intersect($stageTeamIds, $allowed) !== [];
    }

    /** Daftar tim pada satu permohonan yang boleh ditegur/ditanyai oleh pengguna. */
    public static function inquirableTeamsFor(User $u, ServiceRequest $r): array
    {
        return self::teamsWithin($r, self::inquiryReach($u));
    }

    /** ID tim yang boleh ditegur pengguna; null = semua tim. Untuk daftar, hitung sekali lalu pakai teamsWithin per baris. */
    public static function inquiryReach(User $u): ?array
    {
        if ($u->hasRole(Role::Pimpinan, Role::Superadmin) || $u->hasAllTeamSupervision()) {
            return null;
        }

        return self::canInquire($u) ? $u->inquirableTeamIds() : [];
    }

    public static function teamsWithin(ServiceRequest $r, ?array $reach): array
    {
        return $r->stages->pluck('team')->filter()->unique('id')
            ->filter(fn ($t) => $reach === null || in_array($t->id, $reach, true))
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()->all();
    }

    /**
     * Mengubah paket/tugas tim: anggota unit pemilik (atau pengelola yang ditunjuk koordinator),
     * admin website (atas nama tim, tercatat di audit — docs/09 poin 6), dan superadmin.
     */
    public static function canManagePackage(User $u, Package $p): bool
    {
        if ($u->hasCapability(Capability::TeamTasks)) {
            return true;
        }
        if (! in_array($p->team_id, $u->workTeamIds(), true)) {
            return false;
        }
        $managers = TeamMembership::where('team_id', $p->team_id)->where('role', 'anggota')->where('is_package_manager', true)->pluck('user_id');

        return $managers->isEmpty() || $managers->contains($u->id);
    }

    /** Melihat paket (tanpa mengubah): semua peran internal yang menyusun, mengerjakan, atau mengawasi timnya. */
    public static function canViewPackage(User $u, Package $p): bool
    {
        return $u->hasRole(Role::Superadmin, Role::AdminWeb, Role::Pimpinan) || in_array($p->team_id, $u->visibleTeamIds(), true);
    }

    public static function canBuildServices(User $u): bool
    {
        return $u->hasCapability(Capability::Services);
    }

    /** Menu yang tampil di sidebar. */
    public static function nav(User $u): array
    {
        $r = $u->role;
        $items = [['key' => 'beranda', 'label' => 'Beranda', 'href' => '/beranda', 'icon' => 'home']];
        if ($r === Role::Opd) {
            return array_merge($items, [
                ['key' => 'layanan', 'label' => 'Katalog layanan', 'href' => '/layanan', 'icon' => 'layout-grid'],
                ['key' => 'permohonan', 'label' => 'Permohonan saya', 'href' => '/permohonan', 'icon' => 'inbox'],
                ...(OpdAccounts::readsAnnouncements($u) ? [['key' => 'pemberitahuan', 'label' => 'Pemberitahuan', 'href' => '/pemberitahuan', 'icon' => 'megaphone']] : []),
            ]);
        }
        $items[] = ['key' => 'permohonan', 'label' => $u->isWorker() ? 'Antrean kerja' : 'Permohonan', 'href' => '/permohonan', 'icon' => 'inbox'];
        $items[] = ['key' => 'pemberitahuan', 'label' => 'Pemberitahuan ke OPD', 'href' => '/pemberitahuan', 'icon' => 'megaphone'];
        if (OnBehalf::handlesIntakes($u) && (FeatureSwitch::enabled('modul_api') || Intake::whereIn('status', Intake::OPEN)->exists())) {
            $items[] = ['key' => 'titipan', 'label' => 'Titipan berkas', 'href' => '/titipan', 'icon' => 'archive'];
        }
        if ($u->hasRole(Role::AdminWeb, Role::Superadmin, Role::Pimpinan) || $u->visibleTeamIds() || $u->isSupervisor()) {
            $items[] = ['key' => 'paket', 'label' => 'Tugas tim', 'href' => '/paket', 'icon' => 'package', 'group' => 'Katalog'];
        }
        if ($u->hasRole(Role::AdminWeb, Role::Superadmin, Role::Pimpinan) || $u->isCoordinator() || $u->isSupervisor()) {
            $items[] = ['key' => 'tim', 'label' => 'Tim dan sub-tim', 'href' => '/tim', 'icon' => 'users', 'group' => 'Katalog'];
        }
        if (self::canBuildServices($u)) {
            $items[] = ['key' => 'penyusun', 'label' => 'Penyusun layanan', 'href' => '/penyusun', 'icon' => 'workflow', 'group' => 'Katalog'];
            $items[] = ['key' => 'unggulan', 'label' => 'Layanan unggulan', 'href' => '/penyusun/unggulan', 'icon' => 'sparkles', 'group' => 'Katalog'];
        }
        if (AccountAccess::manageableRoles($u) !== []) {
            $items[] = ['key' => 'pengguna', 'label' => AccountAccess::onlyOpd($u) ? 'Akun OPD' : 'Akun pengguna', 'href' => '/admin/pengguna', 'icon' => 'user-cog', 'group' => 'Sistem'];
        }
        foreach ([
            [Capability::ApiAccess, 'akses-api', 'Akses API', 'key-round'],
            [Capability::System, 'email', 'Email dan notifikasi', 'mail'],
            [Capability::Branding, 'identitas', 'Identitas portal', 'image'],
            [Capability::Switches, 'sakelar', 'Sakelar fitur', 'toggle-right'],
            [Capability::Audit, 'audit', 'Jejak audit', 'scroll-text'],
        ] as [$cap, $key, $label, $icon]) {
            if ($u->hasCapability($cap)) {
                $items[] = ['key' => $key, 'label' => $label, 'href' => "/admin/{$key}", 'icon' => $icon, 'group' => 'Sistem'];
            }
        }

        return array_merge($items, Menu::forUser($u));
    }
}
