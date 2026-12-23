<?php

namespace App\Support;

use App\Enums\Capability;
use App\Enums\Role;
use App\Http\Requests\SaveAccountRequest;
use App\Models\Activity;
use App\Models\SupervisionScope;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Menyimpan akun beserta keanggotaan tim dan lingkup pengawasannya, dan mencatat perubahannya di jejak audit. */
final class AccountWriter
{
    /** @return array{0: User, 1: ?string} akun dan sandi acak (null bila sandinya diketik pengelola) */
    public static function create(SaveAccountRequest $req): array
    {
        $random = $req->filled('password') ? null : Passwords::random();
        $u = DB::transaction(function () use ($req, $random) {
            $u = User::create($req->attributesForUser() + ['password' => $random ?? $req->input('password'),
                // Akun yang dibuatkan pengelola tidak perlu konfirmasi email; akun OPD-nya langsung terverifikasi.
                'email_verified_at' => now(),
                ...($req->input('role') === Role::Opd->value ? ['verified_at' => now(), 'verified_via' => 'admin'] : [])]);
            self::syncMemberships($u, $req->memberships());
            self::syncSupervision($u, $req);

            return $u;
        });
        $extra = array_filter([
            $u->membershipLabel() ? "keanggotaan: {$u->membershipLabel()}" : null,
            $u->role === Role::Pegawai && $u->supervisionLabel() ? "lingkup pengawasan: {$u->supervisionLabel()}" : null,
        ]);
        Activity::log(null, 'user_created', "Akun {$u->email} ({$u->role->label()}) dibuat".($extra ? ' ('.implode('; ', $extra).')' : '').'.', true);

        return [$u, $random];
    }

    /** @return ?string sandi acak baru bila diminta */
    public static function update(User $user, SaveAccountRequest $req): ?string
    {
        $d = $req->attributesForUser();
        $random = $req->boolean('random_password') ? Passwords::random() : null;
        $newPassword = $random ?? ($req->input('password') ?: null);
        $before = [$user->membershipLabel(), $user->role === Role::Pegawai ? $user->supervisionLabel() : ''];
        $changes = self::describeChanges($user, $d, $newPassword !== null);
        DB::transaction(function () use ($user, $d, $newPassword, $req) {
            $user->update($d + ($newPassword !== null ? ['password' => $newPassword] : []));
            self::syncMemberships($user, $req->memberships());
            self::syncSupervision($user, $req);
        });
        if ($newPassword !== null) {
            Passwords::endOtherSessions($user, $user->is($req->user()) ? $req->session()->getId() : null);
        }
        $user->forgetMemberships();
        $user->forgetSupervisionScopes();
        $after = [$user->membershipLabel(), $user->role === Role::Pegawai ? $user->supervisionLabel() : ''];
        foreach (['keanggotaan', 'lingkup pengawasan'] as $i => $label) {
            if ($before[$i] !== $after[$i]) {
                $changes[] = "{$label}: ".($before[$i] ?: 'tidak ada').' → '.($after[$i] ?: 'tidak ada');
            }
        }
        Activity::log(null, 'user_updated', "Akun {$user->email} diperbarui".($changes ? ': '.implode('; ', $changes) : '').'.', true);

        return $random;
    }

    /** Ringkasan perubahan untuk jejak audit (UA-13): nama, email, jenis, status aktif, OPD, kata sandi. */
    private static function describeChanges(User $user, array $d, bool $passwordChanged): array
    {
        $out = [];
        foreach (['name' => 'nama', 'email' => 'email', 'title' => 'jabatan'] as $k => $label) {
            if (array_key_exists($k, $d) && $d[$k] !== $user->{$k}) {
                $out[] = "{$label}: {$user->{$k}} → {$d[$k]}";
            }
        }
        if ($d['role'] !== $user->role->value) {
            $out[] = 'jenis: '.$user->role->label().' → '.Role::from($d['role'])->label();
        }
        if ((bool) ($d['is_active'] ?? true) !== $user->is_active) {
            $out[] = ($d['is_active'] ?? true) ? 'diaktifkan' : 'dinonaktifkan';
        }
        if (($d['opd_id'] ?? null) != $user->opd_id) {
            $out[] = 'OPD diubah';
        }
        if ($passwordChanged) {
            $out[] = 'kata sandi diganti';
        }

        return $out;
    }

    /** Samakan keanggotaan dengan isian formulir; tanda pengelola paket dipertahankan untuk keanggotaan yang tetap. */
    private static function syncMemberships(User $u, array $rows): void
    {
        $keep = [];
        foreach ($rows as $row) {
            $m = TeamMembership::firstOrNew(['user_id' => $u->id, 'team_id' => (int) $row['team_id']]);
            $m->role = $row['role'];
            if ($m->role !== 'anggota') {
                $m->is_package_manager = false;
            }
            $m->save();
            $keep[] = $m->id;
        }
        TeamMembership::where('user_id', $u->id)->whereNotIn('id', $keep ?: [0])->delete();
    }

    /**
     * Samakan lingkup pengawasan dengan isian. Pengelola tanpa pengawasan.kelola tidak mengirim bagian ini, jadi lingkup
     * pegawai dibiarkan apa adanya; hanya dibersihkan bila akunnya bukan pegawai lagi.
     */
    private static function syncSupervision(User $u, SaveAccountRequest $req): void
    {
        if ($u->role === Role::Pegawai && ! $req->user()->hasCapability(Capability::Supervision)) {
            return;
        }
        $cfg = $req->supervision();
        SupervisionScope::where('user_id', $u->id)->delete();
        if ($cfg['mode'] === 'all') {
            SupervisionScope::create(['user_id' => $u->id, 'all_teams' => true]);
        }
        foreach ($cfg['bidangs'] as $bidang) {
            SupervisionScope::create(['user_id' => $u->id, 'bidang' => $bidang]);
        }
        foreach ($cfg['team_ids'] as $teamId) {
            SupervisionScope::create(['user_id' => $u->id, 'team_id' => $teamId]);
        }
    }
}
