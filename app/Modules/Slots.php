<?php

namespace App\Modules;

use App\Models\FeatureSwitch;

/**
 * Titik sambung slot halaman UI (docs/08 §3.4).
 * Inti menetapkan nama slot tetap; modul mendaftarkan komponen React + pembuat props server-side.
 * Bila sakelar modul mati atau resolver mengembalikan null, slot tidak dikirim ke peramban.
 */
final class Slots
{
    public const NAMES = [
        'request.detail.aside',
        'request.detail.step',
        'dashboard.internal.bottom',
        'builder.toolbar',
        'services.index.actions',
        'floating.assistant',
        'admin.api-keys.bottom',
    ];

    /** @var array<string, array<string, array{component: string, resolver: ?callable, switch: ?string}>> */
    private static array $registry = [];

    public static function add(string $slot, string $component, ?callable $props = null, ?string $switch = null): void
    {
        $id = $component.'|'.($switch ?? '');
        self::$registry[$slot][$id] = [
            'component' => $component,
            'resolver' => $props,
            'switch' => $switch,
        ];
    }

    /** @return list<array{component: string, props: array}> */
    public static function resolve(string $slot, array $ctx = []): array
    {
        $out = [];
        foreach (self::$registry[$slot] ?? [] as $entry) {
            if ($entry['switch'] && ! FeatureSwitch::enabled($entry['switch'])) {
                continue;
            }
            $props = $entry['resolver'] ? ($entry['resolver'])($ctx) : [];
            if ($props === null) {
                continue;
            }
            $out[] = ['component' => $entry['component'], 'props' => is_array($props) ? $props : []];
        }

        return $out;
    }

    /** @return array<string, list<array{component: string, props: array}>> */
    public static function resolveAll(array $ctx = []): array
    {
        $out = [];
        foreach (array_keys(self::$registry) as $slot) {
            $items = self::resolve($slot, $ctx);
            if ($items !== []) {
                $out[$slot] = $items;
            }
        }

        return $out;
    }

    public static function reset(): void
    {
        self::$registry = [];
    }
}
