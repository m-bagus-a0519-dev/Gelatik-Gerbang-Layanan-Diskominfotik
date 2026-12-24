import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Logo, PageTitle } from '@/components/Brand';
import { Icon } from '@/components/icons';
import { NotificationBell } from '@/components/Notifications';
import { PwaStatusBars } from '@/components/pwa/PwaStatusBars';
import { Slot } from '@/components/Slot';
import { Tapis } from '@/components/Tapis';
import { UserMenu } from '@/components/UserMenu';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Flash } from './Flash';
import { MobileBottomNav } from './MobileBottomNav';

/**
 * Bilah atas navy bertapis untuk anggota tim, koordinator, dan pengawas/pimpinan (docs/16 §2):
 * logo, menu peran tanpa kotak cari, lonceng notifikasi (titik emas), dan menu akun.
 */
export function TopNav({ title, active, children, wide }: { title: string; active?: string; children: ReactNode; wide?: boolean }) {
    const { auth } = usePage<SharedProps>().props;
    const nav = auth!.nav;

    return (
        <>
            <PageTitle title={title} />
            <Flash />
            <div className="min-h-screen bg-canvas">
                <PwaStatusBars authenticated />
                <header className="sticky top-[var(--uji,0px)] z-30 overflow-hidden bg-brand-900 text-white pt-safe">
                    <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                    <div className={cn('relative mx-auto flex h-16 items-center gap-3 px-4 sm:gap-5 sm:px-6', wide ? 'max-w-[1600px]' : 'max-w-7xl')}>
                        <Link href="/beranda" className="min-w-0 shrink">
                            <Logo light />
                        </Link>
                        <nav className="ml-2 hidden flex-1 items-center gap-1 md:flex" aria-label="Navigasi utama">
                            {nav.map((n) => {
                                const isActive = active === n.key;
                                return (
                                    <Link
                                        key={n.key}
                                        href={n.href}
                                        title={n.label}
                                        aria-label={n.label}
                                        className={cn(
                                            'relative inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-3 py-2 text-sm font-medium transition-colors',
                                            isActive ? 'bg-white/12 text-white' : 'text-brand-200 hover:bg-white/8 hover:text-white',
                                        )}
                                    >
                                        <Icon name={n.icon} className={cn('size-4', isActive ? 'text-gold-400' : 'text-brand-300')} />
                                        {/* Layar tablet: ikon saja, supaya menu akun di kanan tidak terdorong keluar layar. */}
                                        <span className={isActive ? 'hidden lg:inline' : 'hidden xl:inline'}>{n.label}</span>
                                        {isActive && <span className="absolute inset-x-3 bottom-0 h-0.5 rounded-full bg-gold-400" />}
                                    </Link>
                                );
                            })}
                        </nav>
                        <div className="ml-auto flex items-center gap-1.5">
                            <NotificationBell dark />
                            <UserMenu dark />
                        </div>
                    </div>
                </header>
                <main className={cn('mx-auto px-4 py-6 pb-24 sm:px-6 md:pb-8 lg:py-8', wide ? 'max-w-[1600px]' : 'max-w-7xl')}>
                    {active === 'paket' && <p className="mb-4 rounded-xl border border-amber-200 bg-[#FCF1DC] px-4 py-2.5 text-xs text-[#7A4A06] md:hidden">Halaman tugas tim lebih nyaman dibuka di komputer.</p>}
                    {children}
                </main>
                <MobileBottomNav active={active} />
            </div>
            <Slot name="floating.assistant" />
        </>
    );
}
