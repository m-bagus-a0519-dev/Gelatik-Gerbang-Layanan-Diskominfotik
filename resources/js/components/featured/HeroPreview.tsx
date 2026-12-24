import { Tapis } from '@/components/Tapis';
import type { Hero } from '@/types';

/** Pratinjau teks hero seperti di halaman depan; isian kosong menampilkan teks bawaan. */
export function HeroPreview({ value, defaults }: { value: Hero; defaults: Hero }) {
    const text = (key: keyof Hero) => value[key].trim() || defaults[key];

    return (
        <div className="flex flex-col">
            <p className="mb-1.5 text-sm font-semibold text-ink">Pratinjau</p>
            <div className="relative flex flex-1 flex-col justify-center overflow-hidden rounded-2xl bg-brand-900 p-6 text-white">
                <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                <div className="relative min-w-0 break-words">
                    <span className="inline-block rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold text-gold-300 ring-1 ring-white/15">{text('badge')}</span>
                    <p className="mt-4 text-3xl font-extrabold leading-[1.08] tracking-[-0.02em]">
                        {text('title')}
                        <span className="block text-gold-400">{text('highlight')}</span>
                    </p>
                    <p className="mt-3 text-sm leading-relaxed text-brand-100/90">{text('description')}</p>
                </div>
            </div>
        </div>
    );
}
