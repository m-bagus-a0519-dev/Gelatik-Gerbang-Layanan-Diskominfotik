import { usePage } from '@inertiajs/react';
import { lazy, Suspense, type ComponentType } from 'react';
import type { SharedProps } from '@/types';

const moduleSlots = import.meta.glob<{ default: ComponentType<Record<string, unknown>> }>('../../../modules/*/resources/js/slots/**/*.tsx');
const modulePages = import.meta.glob<{ default: ComponentType<Record<string, unknown>> }>('../../../modules/*/resources/js/pages/**/*.tsx');
const lazyCache = new Map<string, ComponentType<Record<string, unknown>>>();

function loadSlotComponent(spec: string): ComponentType<Record<string, unknown>> | null {
    if (!spec.startsWith('modul::')) return null;
    if (lazyCache.has(spec)) return lazyCache.get(spec)!;
    const raw = spec.slice('modul::'.length);
    const slash = raw.indexOf('/');
    if (slash < 1) return null;
    const modKey = raw.slice(0, slash).toLowerCase();
    const compPath = raw.slice(slash + 1);

    const findIn = (glob: typeof moduleSlots, folder: 'slots' | 'pages') =>
        Object.entries(glob).find(([k]) => {
            const m = k.match(new RegExp(`/modules/([^/]+)/resources/js/${folder}/(.+)\\.tsx$`));
            return m && m[1].toLowerCase() === modKey && m[2] === compPath;
        });

    const hit = findIn(moduleSlots, 'slots') ?? findIn(modulePages, 'pages');
    if (!hit) return null;
    const Comp = lazy(hit[1]);
    lazyCache.set(spec, Comp);
    return Comp;
}

/**
 * Titik sambung UI halaman (docs/08 §3.4). Hanya merender komponen yang dikirim server lewat prop `slots`
 * (yang sudah disaring sakelar modul dan hak akses di server).
 */
export function Slot({ name, context }: { name: string; context?: Record<string, unknown> }) {
    const items = usePage<SharedProps>().props.slots?.[name] ?? [];
    if (!items.length) return null;
    return (
        <Suspense fallback={null}>
            {items.map((item, i) => {
                const Comp = loadSlotComponent(item.component);
                return Comp ? <Comp key={`${item.component}-${i}`} {...item.props} {...context} /> : null;
            })}
        </Suspense>
    );
}
