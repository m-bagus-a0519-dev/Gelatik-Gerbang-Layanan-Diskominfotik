import { Head, usePage } from '@inertiajs/react';
import type { Brand, SharedProps } from '@/types';

/** Logo dan nama portal dari pengaturan superadmin (Identitas portal). Tanpa logo unggahan, tampil logo bawaan. */

export function useBrand(): Brand {
    return usePage<SharedProps>().props.app;
}

export function BrandMark({ logo, light, className = 'size-8' }: { logo: string | null; light?: boolean; className?: string }) {
    if (logo) return <img src={logo} alt="" className={`${className} shrink-0 rounded-lg object-contain`} />;
    return (
        <svg viewBox="0 0 32 32" className={`${className} shrink-0`} aria-hidden="true">
            <rect width="32" height="32" rx="9" fill={light ? '#ffffff' : '#14306b'} fillOpacity={light ? 0.1 : 1} />
            <path d="M9 20l7-10 7 10" stroke="#f5b83d" strokeWidth="3" fill="none" strokeLinecap="round" strokeLinejoin="round" />
            <circle cx="16" cy="22.5" r="2" fill="#fff" />
        </svg>
    );
}

/** Logo + nama + subjudul. `brand` boleh diberikan langsung (pratinjau di halaman Identitas portal). */
export function Logo({ className, light, brand }: { className?: string; light?: boolean; brand?: Brand }) {
    const shared = useBrand();
    const b = brand ?? shared;
    return (
        <div className={`flex items-center gap-2.5 ${className ?? ''}`}>
            <BrandMark logo={b.logo} light={light} />
            <div className="min-w-0 leading-tight">
                <div className={`truncate text-[15px] font-bold tracking-tight ${light ? 'text-white' : 'text-brand-950'}`}>{b.name}</div>
                {b.subtitle && <div className={`truncate text-[11px] font-medium ${light ? 'text-brand-200' : 'text-slate-500'}`}>{b.subtitle}</div>}
            </div>
        </div>
    );
}

/** Judul tab peramban: "<judul halaman> — <nama portal>". */
export function PageTitle({ title }: { title?: string }) {
    const { name } = useBrand();
    return <Head title={title ? `${title} — ${name}` : name} />;
}
