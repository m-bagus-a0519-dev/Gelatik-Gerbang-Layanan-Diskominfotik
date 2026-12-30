import { Link } from '@inertiajs/react';
import { ArrowRight, Clock, Zap } from 'lucide-react';
import { Icon } from '@/components/icons';
import { cn } from '@/lib/utils';

/**
 * Ubin bergambar 2 kolom Layanan unggulan (docs/16 §3a, §3b, §9a):
 * dipakai di halaman depan publik (ketuk → dialog masuk) dan beranda OPD (ketuk → formulir layanan).
 * Ikon besar, ikon samar di latar, nama, chip perkiraan, ikon petir ⚡ untuk layanan cepat, warna ubin bergantian.
 */

export interface FeaturedServiceItem {
    id: number;
    code: string;
    name: string;
    icon: string;
    category?: string | null;
    description?: string | null;
    keywords?: string | null;
    estimate_label?: string | null;
    is_fast?: boolean;
}

const palettes = [
    { card: 'bg-brand-900 text-white ring-brand-800', iconBox: 'bg-white/15 text-gold-400', ghost: 'text-white/10', chip: 'bg-white/15 text-gold-300', sub: 'text-brand-200' },
    { card: 'bg-[#E7EEFB] text-ink ring-brand-200/80', iconBox: 'bg-brand-900 text-gold-400', ghost: 'text-brand-900/[0.06]', chip: 'bg-white text-brand-700', sub: 'text-muted' },
    { card: 'bg-[#E2F4EE] text-ink ring-emerald-200/80', iconBox: 'bg-[#0B5B46] text-white', ghost: 'text-[#0B5B46]/[0.07]', chip: 'bg-white text-[#0B5B46]', sub: 'text-muted' },
    { card: 'bg-[#FCF1DC] text-ink ring-amber-200/80', iconBox: 'bg-[#7A4A06] text-gold-200', ghost: 'text-[#7A4A06]/[0.07]', chip: 'bg-white text-[#7A4A06]', sub: 'text-muted' },
];

export function FeaturedTiles({
    items,
    onSelect,
    linkPrefix,
    desktopCols = 3,
}: {
    items: FeaturedServiceItem[];
    onSelect?: (item: FeaturedServiceItem) => void;
    linkPrefix?: string;
    desktopCols?: 2 | 3;
}) {
    if (!items.length) return null;

    return (
        <div className={cn('grid grid-cols-2 gap-3', desktopCols === 3 ? 'md:grid-cols-3 md:gap-4' : 'md:grid-cols-2 md:gap-3.5')}>
            {items.slice(0, 6).map((s, idx) => {
                const pal = palettes[idx % palettes.length];
                const body = (
                    <div
                        data-featured-tile
                        className={cn(
                            'group relative flex h-full min-h-[124px] flex-col justify-between overflow-hidden rounded-2xl p-3.5 text-left ring-1 transition hover:-translate-y-0.5 sm:min-h-[140px] sm:p-4',
                            pal.card,
                        )}
                    >
                        {/* Ikon samar di latar belakang */}
                        <Icon name={s.icon} className={cn('pointer-events-none absolute -bottom-3 -right-3 size-20 rotate-[-12deg]', pal.ghost)} />

                        <div className="relative flex items-start justify-between gap-2">
                            <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', pal.iconBox)}>
                                <Icon name={s.icon} className="size-5" />
                            </span>
                            {s.is_fast && (
                                <span title="Layanan cepat" className="inline-flex items-center gap-0.5 rounded-full bg-gold-400 px-2 py-0.5 text-[10px] font-extrabold text-brand-950">
                                    <Zap className="size-3" /> Cepat
                                </span>
                            )}
                        </div>

                        <div className="relative mt-3">
                            <p className="line-clamp-2 text-[13px] font-bold leading-snug sm:text-sm">{s.name}</p>
                            <div className="mt-2 flex flex-wrap items-center justify-between gap-1.5">
                                {s.estimate_label ? (
                                    <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold', pal.chip)}>
                                        <Clock className="size-2.5" /> {s.estimate_label}
                                    </span>
                                ) : (
                                    <span className={cn('text-[10px] font-medium', pal.sub)}>{s.category ?? s.code}</span>
                                )}
                                <ArrowRight className="hidden size-3.5 opacity-60 transition group-hover:translate-x-0.5 group-hover:opacity-100 sm:block" />
                            </div>
                        </div>
                    </div>
                );

                if (onSelect) {
                    return (
                        <button key={s.id} type="button" onClick={() => onSelect(s)} className="block h-full w-full text-left">
                            {body}
                        </button>
                    );
                }

                return (
                    <Link key={s.id} href={`${linkPrefix ?? '/layanan'}/${s.code}/ajukan`} className="block h-full">
                        {body}
                    </Link>
                );
            })}
        </div>
    );
}
