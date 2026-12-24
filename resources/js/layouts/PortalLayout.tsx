import { Link, router, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Logo, PageTitle } from '@/components/Brand';
import { NotificationBell } from '@/components/Notifications';
import { PwaStatusBars } from '@/components/pwa/PwaStatusBars';
import { Slot } from '@/components/Slot';
import { UserMenu } from '@/components/UserMenu';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Flash } from './Flash';
import { MobileBottomNav } from './MobileBottomNav';

/**
 * Tata letak operator OPD (docs/14 & docs/16 §9a):
 * - Desktop: bilah atas dengan menu.
 * - HP (≤768px): menu atas disembunyikan (navigasi bawah sudah ada); bilah atas menampilkan logo,
 *   ikon cari yang membuka kotak cari cepat, dan menu akun.
 */
export default function PortalLayout({ title, active, children, hero }: { title: string; active?: string; children: ReactNode; hero?: ReactNode }) {
    const { auth, app } = usePage<SharedProps>().props;
    const [searchOpen, setSearchOpen] = useState(false);
    const [q, setQ] = useState('');

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        setSearchOpen(false);
        router.get('/layanan', q.trim() ? { q: q.trim() } : {});
    };

    return (
        <>
            <PageTitle title={title} />
            <Flash />
            <div className="min-h-screen bg-canvas">
                <PwaStatusBars authenticated />
                <header className="sticky top-[var(--uji,0px)] z-30 border-b border-line bg-white/95 backdrop-blur pt-safe">
                    <div className="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:gap-6 sm:px-6 md:h-16">
                        <Link href="/beranda" className="min-w-0 shrink">
                            <Logo />
                        </Link>
                        <nav className="hidden flex-1 items-center gap-1 md:flex">
                            {auth!.nav.map((n) => (
                                <Link
                                    key={n.key}
                                    href={n.href}
                                    className={cn(
                                        'rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                        active === n.key ? 'bg-brand-50 text-brand-900' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900',
                                    )}
                                >
                                    {n.label}
                                </Link>
                            ))}
                        </nav>
                        <div className="ml-auto flex items-center gap-1">
                            <button
                                type="button"
                                onClick={() => setSearchOpen((v) => !v)}
                                aria-label="Cari layanan"
                                className="flex size-10 items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 md:hidden"
                            >
                                {searchOpen ? <X className="size-5" /> : <Search className="size-5" />}
                            </button>
                            <div className="hidden md:block">
                                <NotificationBell />
                            </div>
                            <UserMenu />
                        </div>
                    </div>
                    {searchOpen && (
                        <form onSubmit={submitSearch} className="border-t border-slate-100 bg-white px-4 py-2.5 md:hidden">
                            <div className="flex gap-2">
                                <input
                                    type="search"
                                    autoFocus
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari layanan..."
                                    className="h-10 flex-1 rounded-xl border border-line bg-canvas px-3 text-sm text-ink focus:border-brand-400 focus:bg-white focus:outline-none"
                                />
                                <button type="submit" className="rounded-xl bg-brand-900 px-4 text-xs font-bold text-gold-400">
                                    Cari
                                </button>
                            </div>
                        </form>
                    )}
                </header>
                {hero}
                <main className="mx-auto max-w-6xl px-4 py-5 pb-24 sm:px-6 md:py-8 md:pb-10">{children}</main>
                <footer className="mx-auto hidden max-w-6xl px-4 pb-10 text-xs text-slate-400 sm:px-6 md:block">
                    {auth!.user.opd?.name} — {app.name}, {app.institution}
                </footer>
                <MobileBottomNav active={active} />
            </div>
            <Slot name="floating.assistant" />
        </>
    );
}
