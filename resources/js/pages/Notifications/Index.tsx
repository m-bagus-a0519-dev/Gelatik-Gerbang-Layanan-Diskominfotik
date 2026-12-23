import { Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import Shell from '@/layouts/Shell';
import { cn, formatDateTime } from '@/lib/utils';
import type { NotificationItem, Paginated } from '@/types';

/** Semua notifikasi pengguna; tandai sudah dibaca. */

const tone: Record<string, string> = { success: 'bg-emerald-500', warning: 'bg-amber-500', danger: 'bg-rose-500', info: 'bg-brand-500' };

export default function Notifications({ items }: { items: Paginated<NotificationItem> }) {
    return (
        <Shell title="Notifikasi">
            <PageHeader title="Notifikasi" actions={<Button variant="secondary" onClick={() => router.post('/notifikasi/baca-semua')}>Tandai semua dibaca</Button>} />
            <Card>
                {items.data.length === 0 ? <EmptyState icon={<Bell />} title="Belum ada notifikasi" /> : (
                    <ul className="divide-y divide-slate-100">
                        {items.data.map((n) => (
                            <li key={n.id}>
                                <Link href={`/notifikasi/${n.id}`} className={cn('flex gap-4 px-5 py-4 hover:bg-slate-50', !n.read && 'bg-brand-50/40')}>
                                    <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-slate-200' : tone[n.tone ?? 'info'])} />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium text-slate-900">{n.title}</span>
                                        <span className="block text-sm text-slate-600">{n.body}</span>
                                    </span>
                                    <span className="shrink-0 text-xs text-slate-400">{formatDateTime(n.created_at)}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </Shell>
    );
}
