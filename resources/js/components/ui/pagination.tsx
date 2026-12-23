import { router } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

const label = (l: string) => l.replace('&laquo; Previous', '‹').replace('Next &raquo;', '›').replace(/&[a-z]+;/g, '');

/** Navigasi halaman untuk data berpaginasi dari Laravel. Tidak tampil bila hanya satu halaman. */
export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page <= 1) return null;
    return (
        <div className="flex items-center justify-between border-t border-slate-100 px-5 py-3 text-sm text-slate-500">
            <span>{page.from}–{page.to} dari {page.total}</span>
            <div className="flex gap-1">
                {page.links.map((l, i) => (
                    <button key={i} disabled={!l.url} onClick={() => l.url && router.get(l.url, {}, { preserveScroll: true })}
                        className={cn('min-w-8 rounded-md px-2 py-1', l.active ? 'bg-brand-900 text-white' : 'hover:bg-slate-100 disabled:opacity-40')}>
                        {label(l.label)}
                    </button>
                ))}
            </div>
        </div>
    );
}
