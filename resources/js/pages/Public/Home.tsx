import { ArrowRight, Clock, LogIn, Search, Sparkles, Zap } from 'lucide-react';
import { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Logo, PageTitle, useBrand } from '@/components/Brand';
import { FeaturedTiles, type FeaturedServiceItem } from '@/components/FeaturedTiles';
import { Icon } from '@/components/icons';
import { JourneyIllustration } from '@/components/public/JourneyIllustration';
import { LoginDialog, type DemoItem } from '@/components/public/LoginDialog';
import { InstallButton } from '@/components/pwa/InstallFlow';
import { PwaStatusBars } from '@/components/pwa/PwaStatusBars';
import { Slot } from '@/components/Slot';
import { Tapis } from '@/components/Tapis';
import { Flash } from '@/layouts/Flash';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Halaman depan publik ("/") untuk tamu (docs/16 §3, §3a, §3b):
 * - Desktop: bilah atas → hero + ilustrasi → pita emas → Layanan unggulan (opsional) → daftar per kategori → Cara kerja → footer.
 * - HP (≤768px): tanpa hero besar, tanpa ilustrasi alur, tanpa Cara kerja. Layar pertama langsung memuat:
 *   bilah atas tipis (logo + Masuk emas) → satu baris tagline + cari → Layanan unggulan 2 kolom (opsional) → kategori geser horizontal.
 */

interface FeaturedSettings {
    show_desktop: boolean;
    show_mobile: boolean;
    fallback: 'popular' | 'category';
}

interface Props {
    services: FeaturedServiceItem[];
    featured?: FeaturedServiceItem[];
    featuredSettings?: FeaturedSettings;
    demoAccounts: DemoItem[];
    openLogin?: boolean;
    intended?: string | null;
}

const howItWorks = [
    { n: '01', title: 'Pilih layanan & isi formulir', desc: 'OPD memilih layanan dari katalog dan melengkapi formulir beserta dokumen pendukung sekali saja.' },
    { n: '02', title: 'Verifikasi kelengkapan', desc: 'Tim pintu depan memeriksa berkas. Jika ada yang kurang, OPD langsung menerima catatan perbaikan.' },
    { n: '03', title: 'Tim teknis bekerja', desc: 'Setiap tim bekerja sesuai alur — berurutan atau paralel — dan posisi langkah selalu terlihat.' },
    { n: '04', title: 'Terima hasil akhir', desc: 'Dokumen resmi dan lampiran teknis diterbitkan di halaman permohonan dan siap diunduh.' },
];

export default function PublicHome({
    services,
    featured = [],
    featuredSettings = { show_desktop: true, show_mobile: true, fallback: 'popular' },
    demoAccounts,
    openLogin = false,
    intended = null,
}: Props) {
    const brand = useBrand();
    const { hero } = usePage<SharedProps>().props;
    const [query, setQuery] = useState('');
    const [activeCat, setActiveCat] = useState('');
    const [loginOpen, setLoginOpen] = useState(openLogin);
    const [targetService, setTargetService] = useState<{ name: string; code: string } | null>(null);

    const openGeneralLogin = () => {
        setTargetService(null);
        setLoginOpen(true);
    };

    const openApplyLogin = (s: FeaturedServiceItem) => {
        setTargetService({ name: s.name, code: s.code });
        setLoginOpen(true);
    };

    const categories = useMemo(() => {
        const set = new Set<string>();
        services.forEach((s) => set.add(s.category?.trim() || 'Lainnya'));
        return Array.from(set);
    }, [services]);

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        return services.filter((s) => {
            const cat = s.category?.trim() || 'Lainnya';
            if (activeCat && cat !== activeCat) return false;
            if (!q) return true;
            return [s.name, s.description ?? '', cat, s.code].some((v) => v.toLowerCase().includes(q));
        });
    }, [services, query, activeCat]);

    const grouped = useMemo(() => {
        const map = new Map<string, FeaturedServiceItem[]>();
        filtered.forEach((s) => {
            const cat = s.category?.trim() || 'Lainnya';
            map.set(cat, [...(map.get(cat) ?? []), s]);
        });
        return Array.from(map.entries());
    }, [filtered]);

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        document.getElementById('layanan')?.scrollIntoView({ behavior: 'smooth' });
    };

    const activeIntended = targetService ? `/layanan/${targetService.code}/ajukan` : intended;
    const hasFeatured = featured.length > 0 && !query && !activeCat;

    return (
        <>
            <PageTitle title={brand.subtitle} />
            <Flash />
            <div className="min-h-screen bg-canvas text-ink">
                <PwaStatusBars authenticated={false} signingIn={loginOpen} />

                {/* Bilah atas publik: tipis di HP (logo + Masuk emas), lengkap di desktop */}
                <header className="sticky top-0 z-30 overflow-hidden bg-brand-900 text-white pt-safe">
                    <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                    <div className="relative mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:px-6 md:h-16">
                        <a href="#top" className="min-w-0 shrink">
                            <Logo light />
                        </a>
                        <nav className="ml-6 hidden items-center gap-6 text-sm font-medium text-brand-100 md:flex">
                            <a href="#layanan" className="hover:text-gold-400">Layanan</a>
                            <a href="#cara-kerja" className="hover:text-gold-400">Cara kerja</a>
                            <a href="#kontak" className="hover:text-gold-400">Kontak</a>
                        </nav>
                        <div className="ml-auto flex items-center gap-2">
                            <InstallButton label="Pasang" className="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold text-white ring-1 ring-white/30 md:hidden" />
                            <button
                                type="button"
                                onClick={openGeneralLogin}
                                className="inline-flex items-center gap-1.5 rounded-xl bg-gold-400 px-3.5 py-2 text-xs font-bold text-brand-950 transition hover:bg-gold-300 md:px-4 md:text-sm"
                            >
                                <LogIn className="size-4" /> Masuk
                            </button>
                        </div>
                    </div>
                </header>

                {/* HP (≤768px): tanpa hero besar & tanpa ilustrasi; layar pertama langsung tagline + cari + unggulan */}
                <section id="top" className="border-b border-line bg-white px-4 py-4 md:hidden">
                    <p className="text-sm font-extrabold tracking-tight text-ink">
                        {hero.title} <span className="text-brand-600">{hero.highlight}</span>
                    </p>
                    <label className="relative mt-2.5 block">
                        <span className="sr-only">Cari layanan</span>
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Cari layanan: aplikasi, subdomain, data..."
                            className="h-11 w-full rounded-xl border border-line bg-canvas pl-10 pr-4 text-sm text-ink placeholder:text-slate-400 focus:border-brand-400 focus:bg-white focus:outline-none"
                        />
                    </label>
                </section>

                {/* Desktop Hero + Ilustrasi perjalanan permohonan (disembunyikan di HP) */}
                <section className="relative hidden overflow-hidden bg-brand-900 text-white md:block">
                    <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                    <div className="pointer-events-none absolute inset-0 bg-gradient-to-b from-brand-900/20 via-brand-900/50 to-brand-900" />
                    <div className="relative mx-auto grid max-w-6xl items-center gap-10 px-6 py-16 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)] lg:py-20">
                        <div>
                            <span className="inline-flex items-center rounded-full bg-white/10 px-3.5 py-1 text-xs font-semibold text-gold-300 ring-1 ring-white/15">
                                {hero.badge}
                            </span>
                            <h1 className="mt-5 text-5xl font-extrabold leading-[1.06] tracking-[-0.02em] text-white lg:text-[60px]">
                                {hero.title}
                                <span className="block text-gold-400">{hero.highlight}</span>
                            </h1>
                            <p className="mt-5 max-w-xl text-base leading-relaxed text-brand-100/90 lg:text-lg">
                                {hero.description}
                            </p>
                            <form onSubmit={handleSearchSubmit} className="mt-7 flex max-w-lg gap-2.5">
                                <label className="relative flex-1">
                                    <span className="sr-only">Cari layanan</span>
                                    <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="search"
                                        value={query}
                                        onChange={(e) => setQuery(e.target.value)}
                                        placeholder="Cari layanan: aplikasi, subdomain, data..."
                                        className="h-12 w-full rounded-xl bg-white pl-10 pr-4 text-sm text-ink placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-400"
                                    />
                                </label>
                                <button type="submit" className="h-12 shrink-0 rounded-xl bg-gold-400 px-5 text-sm font-bold text-brand-950 transition hover:bg-gold-300">
                                    Cari layanan
                                </button>
                            </form>
                        </div>
                        <JourneyIllustration />
                    </div>
                </section>

                {/* Pita emas (khusus desktop) */}
                <div className="hidden bg-gold-400 text-brand-950 md:block">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-4 gap-y-1.5 px-6 py-3 text-center text-sm font-bold">
                        <span>Untuk seluruh perangkat daerah</span>
                        <span aria-hidden="true">·</span>
                        <span>Satu akun dinas</span>
                        <span aria-hidden="true">·</span>
                        <span>Status setiap langkah terlihat</span>
                        <span aria-hidden="true">·</span>
                        <span>Tanpa surat bolak-balik</span>
                    </div>
                </div>

                {/* Layanan unggulan (opsional per perangkat sesuai pengaturan admin) */}
                {hasFeatured && (featuredSettings.show_mobile || featuredSettings.show_desktop) && (
                    <section
                        data-featured-section
                        className={cn(
                            'mx-auto max-w-6xl px-4 pt-5 sm:px-6 md:pt-12',
                            !featuredSettings.show_mobile && 'hidden',
                            featuredSettings.show_desktop ? 'md:block' : 'md:hidden',
                        )}
                    >
                        <div className="mb-3.5 flex items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 text-base font-extrabold tracking-tight text-ink md:text-2xl">
                                <Sparkles className="size-4 text-gold-500 md:size-5" /> Layanan unggulan
                            </h2>
                            <a href="#layanan" className="text-xs font-bold text-brand-700 hover:underline md:text-sm">
                                Semua ({services.length})
                            </a>
                        </div>
                        <FeaturedTiles items={featured} onSelect={openApplyLogin} desktopCols={3} />
                    </section>
                )}

                {/* Kategori geser horizontal di HP (docs/16 §3b) */}
                {categories.length > 1 && (
                    <div className="mx-auto max-w-6xl px-4 pt-5 md:hidden">
                        <div className="flex gap-2 overflow-x-auto pb-1 scrollbar-thin">
                            <button
                                type="button"
                                onClick={() => setActiveCat('')}
                                className={cn('shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition', !activeCat ? 'bg-brand-900 text-white' : 'border border-line bg-white text-muted')}
                            >
                                Semua ({services.length})
                            </button>
                            {categories.map((cat) => (
                                <button
                                    key={cat}
                                    type="button"
                                    onClick={() => setActiveCat(cat === activeCat ? '' : cat)}
                                    className={cn('shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition', activeCat === cat ? 'bg-brand-900 text-white' : 'border border-line bg-white text-muted')}
                                >
                                    {cat}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {/* Daftar layanan per kategori */}
                <section id="layanan" className="mx-auto max-w-6xl px-4 py-6 sm:px-6 md:py-14">
                    <div className="mb-6 hidden items-end justify-between md:flex">
                        <div>
                            <h2 className="text-[32px] font-extrabold tracking-[-0.02em] text-ink">Katalog layanan aktif</h2>
                            <p className="mt-1 text-sm text-muted">Pilih layanan yang dibutuhkan Perangkat Daerah Anda. Masuk dengan akun dinas untuk langsung mengajukan.</p>
                        </div>
                        {(query || activeCat) && (
                            <button type="button" onClick={() => { setQuery(''); setActiveCat(''); }} className="text-sm font-semibold text-brand-600 hover:underline">
                                Tampilkan semua ({services.length})
                            </button>
                        )}
                    </div>

                    {grouped.length === 0 ? (
                        <div className="rounded-2xl border border-line bg-white p-8 text-center">
                            <p className="text-sm font-semibold text-ink">Tidak ada layanan yang cocok.</p>
                            <p className="mt-1 text-xs text-muted">Coba kata kunci lain atau tampilkan semua kategori.</p>
                        </div>
                    ) : (
                        <div className="space-y-8">
                            {grouped.map(([category, items]) => (
                                <div key={category}>
                                    <div className="mb-3.5 flex items-center gap-3">
                                        <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-900 text-gold-400 md:size-14">
                                            <Icon name={items[0].icon} className="size-5 md:size-6" />
                                        </span>
                                        <div>
                                            <h3 className="text-base font-bold text-ink md:text-lg">{category}</h3>
                                            <p className="text-xs text-muted">{items.length} layanan tersedia</p>
                                        </div>
                                    </div>
                                    <div className="grid gap-3 md:grid-cols-2 md:gap-4">
                                        {items.map((s) => (
                                            <article key={s.id} className="flex flex-col justify-between rounded-2xl border border-line bg-white p-4 transition hover:border-brand-300 md:p-5">
                                                <div>
                                                    <div className="flex items-start justify-between gap-2">
                                                        <h4 className="text-sm font-bold text-ink md:text-base">{s.name}</h4>
                                                        <div className="flex shrink-0 items-center gap-1">
                                                            {s.is_fast && (
                                                                <span className="inline-flex items-center gap-0.5 rounded-full bg-gold-400 px-2 py-0.5 text-[10px] font-extrabold text-brand-950">
                                                                    <Zap className="size-2.5" /> Cepat
                                                                </span>
                                                            )}
                                                            {s.estimate_label && (
                                                                <span className="inline-flex items-center gap-1 rounded-full bg-gold-100 px-2 py-0.5 text-[11px] font-semibold text-[#7A4A06]">
                                                                    <Clock className="size-3" /> {s.estimate_label}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                    {s.description && <p className="mt-1.5 text-xs leading-relaxed text-muted md:mt-2 md:text-sm">{s.description}</p>}
                                                </div>
                                                <div className="mt-3.5 flex items-center justify-between border-t border-slate-100 pt-3">
                                                    <span className="text-xs font-medium text-slate-400">{s.code}</span>
                                                    <button
                                                        type="button"
                                                        onClick={() => openApplyLogin(s)}
                                                        className="inline-flex items-center gap-1.5 text-xs font-bold text-brand-700 hover:text-brand-900 md:text-sm"
                                                    >
                                                        Ajukan <ArrowRight className="size-4" />
                                                    </button>
                                                </div>
                                            </article>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Cara kerja 4 langkah bertapis (khusus desktop; disembunyikan di HP sesuai docs/16 §3b) */}
                <section id="cara-kerja" className="relative hidden overflow-hidden bg-brand-900 text-white md:block">
                    <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                    <div className="relative mx-auto max-w-6xl px-6 py-16">
                        <h2 className="text-[32px] font-extrabold tracking-[-0.02em]">Cara kerja portal</h2>
                        <p className="mt-1 text-sm text-brand-200">Empat langkah jelas yang dapat dipantau bersama oleh OPD dan tim teknis.</p>
                        <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {howItWorks.map((step) => (
                                <div key={step.n} className="rounded-2xl bg-white/8 p-5 ring-1 ring-white/12">
                                    <span className="inline-flex size-9 items-center justify-center rounded-xl bg-gold-400 text-xs font-extrabold text-brand-950">{step.n}</span>
                                    <h3 className="mt-4 text-base font-bold text-white">{step.title}</h3>
                                    <p className="mt-1.5 text-sm leading-relaxed text-brand-200">{step.desc}</p>
                                </div>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Footer */}
                <footer id="kontak" className="border-t border-line bg-white">
                    <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-6 sm:flex-row sm:items-center sm:justify-between sm:px-6 md:py-8">
                        <div>
                            <p className="text-sm font-bold text-ink">{brand.name}</p>
                            <p className="mt-0.5 text-xs text-muted">{brand.institution}</p>
                        </div>
                        <div className="text-xs text-muted sm:text-right">
                            <p>{brand.contact || `Bantuan akun & layanan: Admin ${brand.name}, ${brand.institution}.`}</p>
                            <button type="button" onClick={openGeneralLogin} className="mt-1 font-semibold text-brand-700 hover:underline">
                                Masuk dengan akun dinas
                            </button>
                        </div>
                    </div>
                </footer>
            </div>

            <LoginDialog
                open={loginOpen}
                onOpenChange={setLoginOpen}
                serviceName={targetService?.name}
                intended={activeIntended}
                demoAccounts={demoAccounts}
            />
            <Slot name="floating.assistant" />
        </>
    );
}
