import * as P from '@radix-ui/react-popover';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import type { SharedProps } from '@/types';
import { cn, timeAgo } from '@/lib/utils';

/** Lonceng notifikasi di kepala halaman beserta daftar ringkasnya. */

const toneDot: Record<string, string> = { success: 'bg-emerald-500', warning: 'bg-amber-500', danger: 'bg-rose-500', info: 'bg-brand-500' };

export function NotificationBell({ dark }: { dark?: boolean }) {
    const { notifications } = usePage<SharedProps>().props;
    if (!notifications) return null;
    return (
        <P.Root>
            <P.Trigger
                className={cn('relative rounded-lg p-2 transition-colors', dark ? 'text-brand-100 hover:bg-white/10' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800')}
                aria-label={`Notifikasi, ${notifications.unread} belum dibaca`}
            >
                <Bell className="size-5" />
                {notifications.unread > 0 && (
                    <span className="absolute right-1 top-1 flex min-w-4 items-center justify-center rounded-full bg-gold-400 px-1 text-[10px] font-bold leading-4 text-brand-950">
                        {notifications.unread > 9 ? '9+' : notifications.unread}
                    </span>
                )}
            </P.Trigger>
            <P.Portal>
                <P.Content align="end" sideOffset={8} className="z-50 w-96 overflow-hidden rounded-2xl bg-white shadow-lift ring-1 ring-slate-200">
                    <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                        <span className="text-sm font-semibold text-slate-900">Notifikasi</span>
                        {notifications.unread > 0 && (
                            <button onClick={() => router.post('/notifikasi/baca-semua', {}, { preserveScroll: true })} className="text-xs font-medium text-brand-700 hover:underline">
                                Tandai semua dibaca
                            </button>
                        )}
                    </div>
                    <div className="max-h-96 divide-y divide-slate-100 overflow-y-auto scrollbar-thin">
                        {notifications.latest.length === 0 && <p className="px-4 py-8 text-center text-sm text-slate-500">Belum ada notifikasi.</p>}
                        {notifications.latest.map((n) => (
                            <Link key={n.id} href={`/notifikasi/${n.id}`} className={cn('flex gap-3 px-4 py-3 hover:bg-slate-50', !n.read && 'bg-brand-50/40')}>
                                <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-slate-200' : toneDot[n.tone ?? 'info'])} />
                                <span className="min-w-0">
                                    <span className="block text-sm font-medium text-slate-900">{n.title}</span>
                                    <span className="line-clamp-2 block text-sm text-slate-500">{n.body}</span>
                                    <span className="mt-0.5 block text-xs text-slate-400">{timeAgo(n.created_at)}</span>
                                </span>
                            </Link>
                        ))}
                    </div>
                    <Link href="/notifikasi" className="block border-t border-slate-100 px-4 py-2.5 text-center text-sm font-medium text-brand-800 hover:bg-slate-50">
                        Lihat semua notifikasi
                    </Link>
                </P.Content>
            </P.Portal>
        </P.Root>
    );
}
