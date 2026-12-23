import { Link, usePage } from '@inertiajs/react';
import { Bell, Home, Inbox, LayoutGrid, LogOut, PlusCircle, User as UserIcon } from 'lucide-react';
import { useState } from 'react';
import { Icon } from '@/components/icons';
import { InstallButton } from '@/components/pwa/InstallFlow';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Avatar } from '@/components/ui/misc';
import { signOut } from '@/lib/session';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Navigasi bawah khusus HP (≤768px, docs/14 §1):
 * - OPD: Beranda, Ajukan, Permohonan, Notifikasi
 * - Tim (Anggota/Koordinator): Beranda, Antrean, Notifikasi, Akun
 * - Pengawas/Pimpinan: Ringkasan, Berjalan, Notifikasi, Akun
 */
export function MobileBottomNav({ active }: { active?: string }) {
    const { auth, notifications } = usePage<SharedProps>().props;
    const [accountOpen, setAccountOpen] = useState(false);
    if (!auth) return null;

    const u = auth.user;
    const role = u.role;
    // Admin/superadmin tetap pakai menu samping drawer.
    if (role === 'admin_web' || role === 'superadmin') return null;

    const unread = notifications?.unread ?? 0;
    const isOpd = role === 'opd';
    const isSupervisorOnly = role === 'pimpinan' || (u.can.supervise && !u.can.work && !u.can.coordinate);

    const items = isOpd
        ? [
            { key: 'beranda', label: 'Beranda', href: '/beranda', icon: Home },
            { key: 'layanan', label: 'Ajukan', href: '/layanan', icon: PlusCircle },
            { key: 'permohonan', label: 'Permohonan', href: '/permohonan', icon: Inbox },
            { key: 'notifikasi', label: 'Notifikasi', href: '/notifikasi', icon: Bell, badge: unread },
        ]
        : isSupervisorOnly
            ? [
                { key: 'beranda', label: 'Ringkasan', href: '/beranda', icon: LayoutGrid },
                { key: 'permohonan', label: 'Berjalan', href: '/permohonan?tab=pengawasan', icon: Inbox },
                { key: 'notifikasi', label: 'Notifikasi', href: '/notifikasi', icon: Bell, badge: unread },
            ]
            : [
                { key: 'beranda', label: 'Beranda', href: '/beranda', icon: Home },
                { key: 'permohonan', label: 'Antrean', href: '/permohonan', icon: Inbox },
                { key: 'notifikasi', label: 'Notifikasi', href: '/notifikasi', icon: Bell, badge: unread },
            ];

    const doLogout = () => {
        setAccountOpen(false);
        void signOut();
    };

    return (
        <>
            <nav
                data-mobile-bottom-nav
                aria-label="Navigasi bawah"
                className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white/95 backdrop-blur pb-safe md:hidden"
            >
                <div className="mx-auto grid max-w-lg grid-cols-4">
                    {items.map((item) => {
                        const IconComp = item.icon;
                        const isActive = active === item.key;
                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                className={cn(
                                    'relative flex min-h-[56px] flex-col items-center justify-center gap-0.5 px-1 text-[11px] font-medium transition-colors',
                                    isActive ? 'font-bold text-brand-900' : 'text-muted hover:text-ink',
                                )}
                            >
                                {isActive && <span className="absolute inset-x-4 top-0 h-0.5 rounded-full bg-gold-400" />}
                                <span className="relative">
                                    <IconComp className={cn('size-5', isActive ? 'text-brand-900' : 'text-slate-500')} />
                                    {item.badge && item.badge > 0 ? (
                                        <span className="absolute -right-2 -top-1 flex min-w-4 items-center justify-center rounded-full bg-gold-400 px-1 text-[9px] font-bold leading-4 text-brand-950">
                                            {item.badge > 9 ? '9+' : item.badge}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="truncate">{item.label}</span>
                            </Link>
                        );
                    })}
                    {!isOpd && (
                        <button
                            type="button"
                            onClick={() => setAccountOpen(true)}
                            className="flex min-h-[56px] flex-col items-center justify-center gap-0.5 px-1 text-[11px] font-medium text-muted hover:text-ink"
                        >
                            <UserIcon className="size-5 text-slate-500" />
                            <span>Akun</span>
                        </button>
                    )}
                </div>
            </nav>

            <BottomSheet open={accountOpen} onOpenChange={setAccountOpen} title={u.name} description={u.email}>
                <div className="space-y-4">
                    <div className="flex items-center gap-3 rounded-xl border border-line bg-canvas p-3">
                        <Avatar name={u.name} />
                        <div className="min-w-0">
                            <p className="truncate text-sm font-bold text-ink">{u.role_label}</p>
                            <p className="truncate text-xs text-muted">
                                {u.teams.length > 0 ? u.teams.map((t) => t.name).join(', ') : u.title ?? u.supervision_label ?? '—'}
                            </p>
                        </div>
                    </div>
                    {auth.nav.filter((n) => !['beranda', 'permohonan', 'notifikasi', 'layanan'].includes(n.key)).length > 0 && (
                        <div className="space-y-1">
                            <p className="px-1 text-[11px] font-semibold uppercase tracking-wide text-muted">Menu lainnya</p>
                            <div className="divide-y divide-slate-100 overflow-hidden rounded-xl border border-line bg-white">
                                {auth.nav
                                    .filter((n) => !['beranda', 'permohonan', 'notifikasi', 'layanan'].includes(n.key))
                                    .map((n) => (
                                        <Link
                                            key={n.key}
                                            href={n.href}
                                            onClick={() => setAccountOpen(false)}
                                            className="flex min-h-[44px] items-center gap-3 px-3.5 py-2.5 text-sm font-medium text-ink hover:bg-slate-50"
                                        >
                                            <Icon name={n.icon} className="size-4 text-brand-700" />
                                            <span className="flex-1 truncate">{n.label}</span>
                                        </Link>
                                    ))}
                            </div>
                        </div>
                    )}
                    <div className="flex flex-col gap-2">
                        <Link href="/akun/perangkat" onClick={() => setAccountOpen(false)} className="flex min-h-[44px] items-center justify-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink">Perangkat yang masuk</Link>
                        <InstallButton label="Pasang aplikasi di HP" variant="secondary" className="flex w-full items-center justify-center gap-2 rounded-xl border border-line bg-white px-4 py-3 text-sm font-semibold text-ink hover:bg-slate-50" />
                        <button
                            type="button"
                            onClick={doLogout}
                            className="flex w-full items-center justify-center gap-2 rounded-xl bg-[#FDECEC] px-4 py-3 text-sm font-semibold text-[#8A1F1F]"
                        >
                            <LogOut className="size-4" /> Keluar
                        </button>
                    </div>
                </div>
            </BottomSheet>
        </>
    );
}
