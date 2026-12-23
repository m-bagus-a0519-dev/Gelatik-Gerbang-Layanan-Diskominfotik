import { Link, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Card } from '@/components/ui/card';
import { PageHeader } from '@/components/ui/misc';
import { Pagination } from '@/components/ui/pagination';
import { SearchInput } from '@/components/ui/search-input';
import AppLayout from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/utils';
import type { Paginated } from '@/types';

interface A { id: number; action: string; description: string; internal: boolean; user?: string; role?: string; created_at: string; request?: { id: number; ticket_no: string } | null }

/** Jejak audit seluruh tindakan (superadmin). Hanya baca. */
export default function Audit({ items, filters }: { items: Paginated<A>; filters: { q?: string } }) {
    return (
        <AppLayout title="Jejak audit" active="audit">
            <PageHeader title="Jejak audit" description="Semua tindakan penting tercatat: siapa, apa, dan kapan. Catatan tidak bisa diubah dari aplikasi." />
            <Card>
                <div className="border-b border-slate-100 px-5 py-3">
                    <SearchInput initial={filters.q} onSearch={(q) => router.get('/admin/audit', { q }, { preserveState: true })} placeholder="Cari isi catatan" />
                </div>
                <ul className="divide-y divide-slate-100">
                    {items.data.map((a) => (
                        <li key={a.id} className="grid gap-1 px-5 py-3 sm:grid-cols-[150px_minmax(0,1fr)_200px] sm:gap-4">
                            <span className="text-xs tabular-nums text-slate-500">{formatDateTime(a.created_at)}</span>
                            <span className="text-sm text-slate-800">
                                {a.internal && <Lock className="mr-1.5 inline size-3 text-slate-400" />}
                                {a.description}
                                {a.request && <Link href={`/permohonan/${a.request.id}`} className="ml-2 text-xs font-medium text-brand-700 hover:underline">{a.request.ticket_no}</Link>}
                            </span>
                            <span className="truncate text-xs text-slate-500">{a.user ? `${a.user}${a.role ? `, ${a.role}` : ''}` : 'Sistem'}</span>
                        </li>
                    ))}
                </ul>
                <Pagination page={items} />
            </Card>
        </AppLayout>
    );
}
