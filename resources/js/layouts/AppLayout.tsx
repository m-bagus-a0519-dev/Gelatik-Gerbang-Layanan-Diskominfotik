import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Menu, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { BrandMark, Logo, PageTitle } from '@/components/Brand';
import { Icon } from '@/components/icons';
import { NotificationBell } from '@/components/Notifications';
import { PwaStatusBars } from '@/components/pwa/PwaStatusBars';
import { Slot } from '@/components/Slot';
import { Tapis } from '@/components/Tapis';
import { UserMenu } from '@/components/UserMenu';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Flash } from './Flash';
import { TopNav } from './TopNav';

/**
 * Tata letak peran internal (docs/16 §2 & §9):
 * - Anggota tim, koordinator, dan pengawas/pimpinan memakai bilah atas navy (TopNav).
 * - Admin website dan superadmin memakai menu samping bertapis yang bisa disempitkan (248px ↔ 72px,
 *   tersimpan di localStorage kunci "menuSempit").
 */

function readCollapsed(): boolean {
    try {
        return typeof window !== 'undefined' && window.localStorage.getItem('menuSempit') === '1';
    } catch {
        return false;
    }
}

export default function AppLayout({ title, active, children, wide }: { title: string; active?: string; children: ReactNode; wide?: boolean }) {
    const { auth, app } = usePage<SharedProps>().props;
    const role = auth!.user.role;
    const isAdminSidebar = role === 'admin_web' || role === 'superadmin';

    const [open, setOpen] = useState(false);
    const [collapsed, setCollapsed] = useState<boolean>(readCollapsed);

    useEffect(() => {
        try {
            window.localStorage.setItem('menuSempit', collapsed ? '1' : '0');
        } catch {
            // Abaikan bila penyimpanan lokal tidak tersedia (mode privat / kebijakan peramban).
        }
    }, [collapsed]);

    if (!isAdminSidebar) {
        return (
            <TopNav title={title} active={active} wide={wide}>
                {children}
            </TopNav>
        );
    }

    const nav = auth!.nav;
    const groups: { name: string | null; items: typeof nav }[] = [];
    nav.forEach((n) => {
        const g = n.group ?? null;
        const last = groups[groups.length - 1];
        if (last && last.name === g) last.items.push(n);
        else groups.push({ name: g, items: [n] });
    });

    const renderSidebar = (narrow: boolean) => (
        <div className="relative flex h-full flex-col overflow-hidden bg-brand-900 text-brand-100">
            <Tapis className="pointer-events-none absolute inset-x-0 top-0 h-40 text-gold-400" opacity={0.13} />
            <div className="pointer-events-none absolute inset-x-0 top-0 h-40 bg-gradient-to-b from-transparent to-brand-900" />
            <div className={cn('relative flex items-center justify-between pt-5 pb-5', narrow ? 'px-3 justify-center' : 'px-4')}>
                {narrow ? (
                    <Link href="/beranda" title="Beranda">
                        <BrandMark logo={app.logo} light className="size-9" />
                    </Link>
                ) : (
                    <Logo light />
                )}
            </div>
            <button
                type="button"
                onClick={() => setCollapsed((v) => !v)}
                aria-label={narrow ? 'Lebarkan menu samping' : 'Sempitkan menu samping'}
                title={narrow ? 'Lebarkan menu' : 'Sempitkan menu'}
                className="relative mx-auto mb-3 hidden size-7 items-center justify-center rounded-lg bg-white/10 text-brand-200 transition hover:bg-white/20 hover:text-white lg:flex"
            >
                {narrow ? <ChevronRight className="size-4" /> : <ChevronLeft className="size-4" />}
            </button>
            <nav className={cn('relative flex-1 space-y-5 overflow-y-auto scrollbar-thin', narrow ? 'px-2' : 'px-3')}>
                {groups.map((g, i) => (
                    <div key={i}>
                        {g.name && !narrow && <p className="mb-1.5 px-3 text-xs font-medium text-brand-300/80">{g.name}</p>}
                        {g.name && narrow && <div className="mx-2 my-2 h-px bg-white/10" />}
                        <div className="space-y-0.5">
                            {g.items.map((n) => {
                                const isActive = active === n.key;
                                return (
                                    <Link
                                        key={n.key}
                                        href={n.href}
                                        title={narrow ? n.label : undefined}
                                        onClick={() => setOpen(false)}
                                        className={cn(
                                            'group relative flex items-center rounded-lg py-2 text-sm font-medium transition-colors',
                                            narrow ? 'justify-center px-2' : 'gap-3 px-3',
                                            isActive ? 'bg-white/12 text-white' : 'text-brand-200 hover:bg-white/6 hover:text-white',
                                        )}
                                    >
                                        {isActive && <span className="absolute inset-y-1.5 left-0 w-[3px] rounded-r bg-gold-400" />}
                                        <Icon name={n.icon} className={cn('size-[18px] shrink-0', isActive ? 'text-gold-400' : 'text-brand-300 group-hover:text-brand-100')} />
                                        {!narrow && <span className="truncate">{n.label}</span>}
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </nav>
            <div className={cn('relative border-t border-white/10 p-3', narrow && 'flex justify-center px-2')}>
                <UserMenu dark compact={narrow} />
            </div>
        </div>
    );

    return (
        <>
            <PageTitle title={title} />
            <Flash />
            <div className={cn('min-h-screen transition-[padding] duration-200', collapsed ? 'lg:pl-[72px]' : 'lg:pl-[248px]')}>
                <aside className={cn('fixed top-[var(--uji,0px)] bottom-0 left-0 z-30 hidden transition-[width] duration-200 lg:block', collapsed ? 'w-[72px]' : 'w-[248px]')}>
                    {renderSidebar(collapsed)}
                </aside>
                {open && (
                    <div className="fixed inset-x-0 top-[var(--uji,0px)] bottom-0 z-40 lg:hidden">
                        <div className="absolute inset-0 bg-brand-950/50" onClick={() => setOpen(false)} />
                        <aside className="absolute inset-y-0 left-0 w-[248px]">{renderSidebar(false)}</aside>
                        <button className="absolute left-[248px] top-3 ml-2 rounded-lg bg-white p-2" onClick={() => setOpen(false)} aria-label="Tutup menu">
                            <X className="size-5" />
                        </button>
                    </div>
                )}
                <PwaStatusBars authenticated />
                <header className="sticky top-[var(--uji,0px)] z-20 flex h-14 items-center gap-3 border-b border-line bg-canvas/85 px-4 backdrop-blur sm:px-6 lg:px-8">
                    <button className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" onClick={() => setOpen(true)} aria-label="Buka menu">
                        <Menu className="size-5" />
                    </button>
                    <div className="min-w-0 flex-1 truncate text-sm text-muted">
                        <span className="font-medium text-ink">{auth!.user.title || auth!.user.role_label}</span>
                    </div>
                    <NotificationBell />
                </header>
                <main className={cn('mx-auto px-4 py-6 sm:px-6 lg:px-8 lg:py-8', wide ? 'max-w-[1600px]' : 'max-w-7xl')}>
                    {['penyusun', 'unggulan', 'paket', 'pengguna', 'sakelar', 'identitas', 'tema', 'akses-api', 'email', 'audit'].includes(active ?? '') && (
                        <div className="mb-4 rounded-xl border border-amber-200 bg-[#FCF1DC] px-4 py-2.5 text-xs text-[#7A4A06] md:hidden">
                            Halaman penyusun layanan, tugas tim, dan administrasi lebih nyaman dibuka di komputer.
                        </div>
                    )}
                    {app.demo_warning && (
                        <div role="alert" className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-900">
                            <b className="font-semibold">Login cepat akun demo sedang aktif.</b> Siapa pun bisa masuk sebagai superadmin. Isi PORTAL_DEMO_LOGIN=false di .env.
                        </div>
                    )}
                    {children}
                </main>
            </div>
            <Slot name="floating.assistant" />
        </>
    );
}
