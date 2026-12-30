import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn, initials, requestStatus, stageStatus } from '@/lib/utils';
import { Badge } from './badge';

/** Komponen kecil: Avatar, lencana status permohonan/tahap, EmptyState, PageHeader, ProgressBar, Tabs. */

export function Avatar({ name, className }: { name: string; className?: string }) {
    return (
        <span className={cn('inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-semibold text-brand-800', className)}>
            {initials(name)}
        </span>
    );
}

export function RequestStatusBadge({ status }: { status: string }) {
    const s = requestStatus[status] ?? { label: status, tone: 'slate' as const };
    return <Badge tone={s.tone} dot>{s.label}</Badge>;
}

export function StageStatusBadge({ status }: { status: string }) {
    const s = stageStatus[status] ?? { label: status, tone: 'slate' as const };
    return <Badge tone={s.tone}>{s.label}</Badge>;
}

export function EmptyState({ icon, title, children, action }: { icon?: ReactNode; title: string; children?: ReactNode; action?: ReactNode }) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
            {icon && <div className="mb-3 flex size-11 items-center justify-center rounded-xl bg-slate-100 text-slate-500 [&_svg]:size-5">{icon}</div>}
            <p className="font-semibold text-slate-800">{title}</p>
            {children && <p className="mt-1 max-w-sm text-sm text-slate-500">{children}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}

export function PageHeader({ title, description, actions, back }: { title: ReactNode; description?: ReactNode; actions?: ReactNode; back?: { href: string; label: string } }) {
    return (
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div className="min-w-0">
                {back && (
                    <Link href={back.href} className="mb-2 inline-flex text-sm font-medium text-slate-500 hover:text-brand-800">
                        ‹ {back.label}
                    </Link>
                )}
                <h1 className="text-2xl font-bold tracking-tight text-slate-900">{title}</h1>
                {description && <p className="mt-1 max-w-2xl text-[15px] text-slate-500">{description}</p>}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>}
        </div>
    );
}

export function ProgressBar({ value, className }: { value: number; className?: string }) {
    return (
        <div className={cn('h-1.5 w-full overflow-hidden rounded-full bg-slate-100', className)}>
            <div className="h-full rounded-full bg-gradient-to-r from-brand-700 to-brand-500 transition-all" style={{ width: `${value}%` }} />
        </div>
    );
}

/**
 * Tab horizontal. Lebih dari empat tab di layar sempit (U-5) berubah menjadi daftar pilihan agar tidak perlu digeser;
 * label tab harus berupa teks agar bisa tampil di daftar itu.
 */
export function Tabs<T extends string>({ value, onChange, items }: { value: T; onChange: (v: T) => void; items: { value: T; label: ReactNode; count?: number }[] }) {
    const compact = items.length > 4;
    return (
        <>
            {compact && (
                <select value={value} onChange={(e) => onChange(e.target.value as T)} aria-label="Pilih tab"
                    className="mb-1 h-10 w-full rounded-lg bg-white px-3 text-sm font-medium text-slate-800 ring-1 ring-slate-200 sm:hidden">
                    {items.map((it) => (
                        <option key={it.value} value={it.value}>{typeof it.label === 'string' ? it.label : it.value}{it.count ? ` (${it.count})` : ''}</option>
                    ))}
                </select>
            )}
            <div role="tablist" className={cn('gap-1 overflow-x-auto overflow-y-hidden border-b border-slate-200 scrollbar-thin', compact ? 'hidden sm:flex' : 'flex')}>
                {items.map((it) => (
                    <button
                        key={it.value}
                        role="tab"
                        aria-selected={value === it.value}
                        onClick={() => onChange(it.value)}
                        className={cn(
                            '-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 pb-2.5 pt-1 text-sm font-medium transition-colors',
                            value === it.value ? 'border-brand-800 text-brand-900' : 'border-transparent text-slate-500 hover:text-slate-800',
                        )}
                    >
                        {it.label}
                        {it.count !== undefined && it.count > 0 && (
                            <span className={cn('rounded-full px-1.5 text-[11px] font-semibold', value === it.value ? 'bg-brand-900 text-white' : 'bg-slate-200 text-slate-600')}>{it.count}</span>
                        )}
                    </button>
                ))}
            </div>
        </>
    );
}
