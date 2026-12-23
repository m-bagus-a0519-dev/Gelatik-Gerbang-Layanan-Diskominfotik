<?php

namespace App\Support;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\User;

/**
 * Siapa boleh mengelola akun jenis apa (docs/19 §2): admin website hanya OPD; ditambah akun_internal.kelola juga
 * pegawai dan pimpinan; superadmin semuanya. Akun admin website dan superadmin hanya lewat superadmin.
 */
final class AccountAccess
{
    /** @return list<Role> */
    public static function manageableRoles(User $actor): array
    {
        if ($actor->isSuperadmin()) {
            return Role::cases();
        }

        return [
            ...($actor->hasCapability(Capability::OpdAccounts) ? [Role::Opd] : []),
            ...($actor->hasCapability(Capability::InternalAccounts) ? [Role::Pegawai, Role::Pimpinan] : []),
        ];
    }

    public static function canManage(User $actor, Role $role): bool
    {
        return in_array($role, self::manageableRoles($actor), true);
    }

    /** Pengelola yang hanya mengurus akun OPD melihat halaman ringkas "Akun OPD". */
    public static function onlyOpd(User $actor): bool
    {
        return self::manageableRoles($actor) === [Role::Opd];
    }
}
