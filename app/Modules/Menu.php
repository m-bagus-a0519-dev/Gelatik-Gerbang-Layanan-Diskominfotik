<?php

namespace App\Modules;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\FeatureSwitch;
use App\Models\User;

/**
 * Titik sambung menu sidebar (docs/08 §3.3). Modul mendaftarkan item menu lewat Menu::add();
 * Access::nav() menggabungkannya setelah menu inti dengan menyaring status sakelar, peran, dan kewenangan pengguna.
 */
final class Menu
{
    /** @var list<array{key: string, label: string, href: string, icon: string, group?: string, roles?: list<string>, capability?: ?Capability, switch?: ?string}> */
    private static array $items = [];

    /**
     * @param array{key: string, label: string, href: string, icon?: string, group?: string, roles?: list<string|Role>, capability?: Capability} $item
     */
    public static function add(array $item, ?string $switch = null): void
    {
        $roles = array_map(fn ($r) => $r instanceof Role ? $r->value : (string) $r, $item['roles'] ?? []);
        self::$items[$item['key']] = [
            'key' => $item['key'],
            'label' => $item['label'],
            'href' => $item['href'],
            'icon' => $item['icon'] ?? 'layers',
            'group' => $item['group'] ?? 'Modul',
            'roles' => $roles,
            'capability' => $item['capability'] ?? null,
            'switch' => $switch,
        ];
    }

    /** Item menu modul yang boleh dilihat pengguna ini (sakelar aktif & peran cocok). */
    public static function forUser(User $u): array
    {
        $out = [];
        foreach (self::$items as $item) {
            if (! empty($item['switch']) && ! FeatureSwitch::enabled($item['switch'])) {
                continue;
            }
            $roles = $item['roles'] ?? [];
            if ($roles !== [] && ! $u->isSuperadmin() && ! in_array($u->role->value, $roles, true)) {
                continue;
            }
            if ($item['capability'] && ! $u->hasCapability($item['capability'])) {
                continue;
            }
            $out[] = [
                'key' => $item['key'],
                'label' => $item['label'],
                'href' => $item['href'],
                'icon' => $item['icon'],
                'group' => $item['group'],
            ];
        }

        return $out;
    }

    public static function reset(): void
    {
        self::$items = [];
    }
}
