import { Link } from '@inertiajs/react';
import { ArrowRight, ChevronRight, Clock, Columns2, LayoutGrid, Search, Siren, X, Zap } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Icon } from '@/components/icons';
import { matchesService } from '@/lib/service-search';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { buttonClass } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import PortalLayout from '@/layouts/PortalLayout';
import { cn } from '@/lib/utils';

/**
 * Katalog layanan OPD (docs/17 §6):
 * - Mobile (< lg): kepala ringkas, kotak cari + 1 baris chip kategori gulir horizontal tanpa scrollbar,
 *   daftar layanan padat siap ketuk → buka BottomSheet pratinjau alur & tombol Ajukan layanan.
 * - Desktop (≥ lg): Split-View (kiri daftar, kanan pratinjau alur & tim terlibat) dengan pilihan mode Grid 3 kolom.
 */

interface Svc {
    id: number;
    code: string;
    name: string;
    icon: string;
    category: string;
    description: string;
    keywords?: string | null;
    estimate_label?: string | null;
    is_fast?: boolean;
    featured?: boolean;
    emergency: boolean;
    phases: { name: string; teams: string[] }[];
}

const VIEW_KEY = 'katalogDesktopView';

function readView(): 'split' | 'grid' {
    try {
        const v = typeof window !== 'undefined' ? window.localStorage.getItem(VIEW_KEY) : null;
        return v === 'grid' ? 'grid' : 'split';
    } catch {
        return 'split';
    }
}

function estimateOf(s: Svc): string {
    if (s.emergency) return 'Segera';
    if (s.estimate_label) return s.estimate_label;
    return s.phases.length > 1 ? 'Bertahap' : '1 bagian';
}

export default function Catalog({ services }: { services: Svc[] }) {
    const [q, setQ] = useState(() => new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '').get('q') ?? '');
    const [cat, setCat] = useState<string | null>(null);
    const [viewMode, setViewMode] = useState<'split' | 'grid'>(readView);
    const [selectedId, setSelectedId] = useState<number | null>(() => services[0]?.id ?? null);
    const [mobilePreview, setMobilePreview] = useState<Svc | null>(null);

    const cats = useMemo(() => {
        const counts = new Map<string, number>();
        services.forEach((s) => counts.set(s.category, (counts.get(s.category) ?? 0) + 1));
        return Array.from(counts.entries());
    }, [services]);

    const emergencySvc = useMemo(() => services.find((s) => s.emergency) ?? null, [services]);

    const list = useMemo(() => {
        const term = q.trim();
        return services.filter(
            (s) =>
                (!cat || s.category === cat) &&
                (!term || matchesService(term, s)),
        );
    }, [services, cat, q]);

    useEffect(() => {
        if (!list.some((s) => s.id === selectedId)) {
            setSelectedId(list[0]?.id ?? null);
        }
    }, [list, selectedId]);

    const selectedSvc = useMemo(
        () => list.find((s) => s.id === selectedId) ?? list[0] ?? null,
        [list, selectedId],
    );

    const switchView = (mode: 'split' | 'grid') => {
        setViewMode(mode);
        try {
            window.localStorage.setItem(VIEW_KEY, mode);
        } catch {
            // Abaikan.
        }
    };

    return (
        <PortalLayout title="Katalog layanan" active="layanan">
            {/* Pita akses cepat layanan darurat (muncul bila ada layanan darurat dan tidak sedang disaring) */}
            {emergencySvc && !cat && !q && (
                <Link
                    href={`/layanan/${emergencySvc.code}/ajukan`}
                    className="mb-4 flex items-center gap-3 rounded-2xl border border-rose-200 bg-[#FDECEC] px-4 py-3 text-xs text-[#8A1F1F] transition hover:bg-rose-100/80 sm:text-sm"
                >
                    <Siren className="size-4 shrink-0" />
                    <span className="min-w-0 flex-1 font-semibold">
                        Darurat: {emergencySvc.name}
                        <span className="hidden font-normal text-[#8A1F1F]/80 sm:inline"> — berkas diloloskan otomatis agar tim langsung bertindak.</span>
                    </span>
                    <span className="inline-flex shrink-0 items-center gap-1 font-bold">
                        Laporkan <ArrowRight className="size-3.5" />
                    </span>
                </Link>
            )}

            {/* Kepala halaman: ringkas di HP, lengkap dengan pemilih mode di desktop */}
            <div className="mb-4 md:hidden">
                <h1 className="text-xl font-extrabold tracking-[-0.02em] text-ink">Ajukan layanan</h1>
            </div>
            <div className="hidden md:block">
                <PageHeader
                    title="Katalog layanan"
                    description="Pilih layanan yang Anda butuhkan. Setiap layanan menampilkan alur bagian dan tim yang terlibat sebelum Anda mengajukan."
                    actions={
                        <div className="hidden items-center rounded-xl bg-slate-200/70 p-0.5 text-xs font-semibold lg:inline-flex">
                            <button
                                type="button"
                                onClick={() => switchView('split')}
                                className={cn('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition', viewMode === 'split' ? 'bg-white text-ink shadow-soft' : 'text-muted hover:text-ink')}
                            >
                                <Columns2 className="size-3.5" /> Daftar dan rincian
                            </button>
                            <button
                                type="button"
                                onClick={() => switchView('grid')}
                                className={cn('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition', viewMode === 'grid' ? 'bg-white text-ink shadow-soft' : 'text-muted hover:text-ink')}
                            >
                                <LayoutGrid className="size-3.5" /> Kotak
                            </button>
                        </div>
                    }
                />
            </div>

            {/* Bilah cari + 1 baris chip kategori gulir horizontal (tanpa menumpuk 2 baris di HP) */}
            <div className="mb-4 space-y-2.5 md:mb-5 md:flex md:items-center md:gap-3 md:space-y-0">
                <label className="flex h-11 items-center gap-2 rounded-xl border border-line bg-white px-3.5 focus-within:border-brand-400 md:h-10 md:w-72 md:shrink-0">
                    <Search className="size-4 shrink-0 text-slate-400" aria-hidden />
                    <input
                        type="search"
                        aria-label="Cari layanan"
                        placeholder="Cari layanan (subdomain, PSE, rapat…)"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        className="min-w-0 flex-1 border-0 bg-transparent text-sm text-ink outline-none placeholder:text-slate-400"
                    />
                    {q && (
                        <button type="button" aria-label="Hapus pencarian" onClick={() => setQ('')} className="rounded-md p-1 text-slate-400 hover:text-ink">
                            <X className="size-3.5" />
                        </button>
                    )}
                </label>

                <div className="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-0.5 scrollbar-none md:mx-0 md:flex-1 md:px-0">
                    <button
                        type="button"
                        onClick={() => setCat(null)}
                        className={cn(
                            'inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-full px-3.5 text-xs font-semibold ring-1 ring-inset transition',
                            cat === null ? 'bg-brand-900 text-white ring-brand-900' : 'bg-white text-muted ring-line hover:text-ink',
                        )}
                    >
                        <span>Semua</span>
                        <span className={cn('rounded-full px-1.5 text-[10px] font-bold', cat === null ? 'bg-gold-400 text-brand-950' : 'bg-canvas text-muted')}>
                            {services.length}
                        </span>
                    </button>
                    {cats.map(([c, count]) => {
                        const on = cat === c;
                        return (
                            <button
                                key={c}
                                type="button"
                                onClick={() => setCat(on ? null : c)}
                                className={cn(
                                    'inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-full px-3.5 text-xs font-semibold ring-1 ring-inset transition',
                                    on ? 'bg-brand-900 text-white ring-brand-900' : 'bg-white text-muted ring-line hover:text-ink',
                                )}
                            >
                                <span>{c}</span>
                                <span className={cn('rounded-full px-1.5 text-[10px] font-bold', on ? 'bg-gold-400 text-brand-950' : 'bg-canvas text-muted')}>
                                    {count}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            {list.length === 0 ? (
                <Card className="rounded-2xl border border-line shadow-none ring-0">
                    <EmptyState icon={<Search />} title="Tidak ada layanan yang cocok">
                        Coba kata kunci lain atau pilih kategori Semua.
                    </EmptyState>
                </Card>
            ) : (
                <>
                    {/* Mobile (< lg): daftar ringkas siap ketuk → buka BottomSheet pratinjau alur */}
                    <ul className="divide-y divide-slate-100 overflow-hidden rounded-2xl border border-line bg-white lg:hidden">
                        {list.map((s) => (
                            <li key={s.id}>
                                <button
                                    type="button"
                                    onClick={() => setMobilePreview(s)}
                                    className="flex min-h-[64px] w-full items-center gap-3 px-4 py-3 text-left transition active:bg-slate-50"
                                >
                                    <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', s.emergency ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-brand-50 text-brand-800')}>
                                        <Icon name={s.icon} className="size-5" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-center gap-1.5">
                                            <span className="truncate text-[15px] font-bold text-ink">{s.name}</span>
                                            {s.emergency && <span className="shrink-0 rounded bg-[#FDECEC] px-1.5 py-0.5 text-[10px] font-bold text-[#8A1F1F]">Darurat</span>}
                                        </span>
                                        <span className="mt-0.5 block truncate text-xs text-muted">{s.description}</span>
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1 text-[11px] font-semibold text-muted">
                                        <span className={s.emergency ? 'text-[#8A1F1F]' : undefined}>{estimateOf(s)}</span>
                                        <ChevronRight className="size-4 text-slate-300" />
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>

                    {/* Desktop (≥ lg): Split-View atau Grid 3 kolom */}
                    {viewMode === 'split' ? (
                        <div className="hidden gap-5 lg:grid lg:grid-cols-[minmax(350px,410px)_minmax(0,1fr)] lg:items-start">
                            <div className="space-y-2">
                                <p className="px-1 text-xs text-muted">
                                    Menampilkan <b className="text-ink">{list.length}</b> layanan
                                </p>
                                <div className="space-y-2">
                                    {list.map((s) => {
                                        const on = selectedSvc?.id === s.id;
                                        return (
                                            <button
                                                key={s.id}
                                                type="button"
                                                onClick={() => setSelectedId(s.id)}
                                                className={cn(
                                                    'flex w-full items-start gap-3 rounded-2xl border bg-white p-3.5 text-left transition',
                                                    on ? 'border-brand-400 bg-brand-50/40 ring-1 ring-brand-200' : 'border-line hover:border-slate-300 hover:bg-slate-50/60',
                                                )}
                                            >
                                                <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-xl', s.emergency ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-brand-50 text-brand-800')}>
                                                    <Icon name={s.icon} className="size-4" />
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="truncate text-sm font-bold text-ink">{s.name}</span>
                                                        <span className={cn('shrink-0 text-[11px] font-semibold', s.emergency ? 'text-[#8A1F1F]' : 'text-muted')}>
                                                            {estimateOf(s)}
                                                        </span>
                                                    </div>
                                                    <p className="mt-0.5 line-clamp-1 text-xs text-muted">{s.description}</p>
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            <aside className="sticky top-20 rounded-2xl border border-line bg-white p-6">
                                {selectedSvc && <ServiceDetailPanel s={selectedSvc} />}
                            </aside>
                        </div>
                    ) : (
                        <div className="hidden gap-4 lg:grid lg:grid-cols-3">
                            {list.map((s) => (
                                <div key={s.id} className="flex flex-col rounded-2xl border border-line bg-white p-5 transition hover:border-brand-300 hover:shadow-soft">
                                    <div className="flex items-start justify-between gap-3">
                                        <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', s.emergency ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-brand-50 text-brand-800')}>
                                            <Icon name={s.icon} className="size-5" />
                                        </span>
                                        <span className={cn('rounded-full px-2.5 py-0.5 text-[11px] font-semibold', s.emergency ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-canvas text-muted')}>
                                            {estimateOf(s)}
                                        </span>
                                    </div>
                                    <p className="mt-3 text-[11px] font-semibold text-muted">{s.category}</p>
                                    <h3 className="mt-0.5 text-base font-bold text-ink">{s.name}</h3>
                                    <p className="mt-1.5 line-clamp-2 flex-1 text-sm text-muted">{s.description}</p>
                                    <div className="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3.5">
                                        <span className="text-xs text-muted">{s.phases.length} bagian alur</span>
                                        <Link href={`/layanan/${s.code}/ajukan`} className={buttonClass({ variant: s.emergency ? 'danger' : 'primary', size: 'sm' })}>
                                            {s.emergency ? 'Laporkan' : 'Ajukan'}
                                        </Link>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </>
            )}

            {/* BottomSheet pratinjau alur layanan khusus HP */}
            {mobilePreview && (
                <BottomSheet
                    open
                    onOpenChange={(o) => !o && setMobilePreview(null)}
                    title={mobilePreview.name}
                    description={`${mobilePreview.category} · ${estimateOf(mobilePreview)}`}
                >
                    <ServiceDetailPanel s={mobilePreview} compact />
                </BottomSheet>
            )}
        </PortalLayout>
    );
}

function ServiceDetailPanel({ s, compact = false }: { s: Svc; compact?: boolean }) {
    return (
        <div className="space-y-5">
            {!compact && (
                <div className="flex items-start gap-4">
                    <span className={cn('flex size-12 shrink-0 items-center justify-center rounded-2xl', s.emergency ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-brand-900 text-gold-400')}>
                        <Icon name={s.icon} className="size-6" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="rounded-md bg-canvas px-2 py-0.5 text-[11px] font-semibold text-muted">{s.category}</span>
                            <span className="inline-flex items-center gap-1 rounded-md bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-800">
                                {s.is_fast ? <Zap className="size-3" /> : <Clock className="size-3" />} {estimateOf(s)}
                            </span>
                            {s.emergency && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold text-[#8A1F1F]">
                                    <Siren className="size-3" /> Darurat
                                </span>
                            )}
                        </div>
                        <h2 className="mt-1.5 text-xl font-extrabold tracking-tight text-ink">{s.name}</h2>
                    </div>
                </div>
            )}

            <p className="text-sm leading-relaxed text-muted">{s.description}</p>

            <div className="rounded-2xl border border-line bg-canvas p-4">
                <p className="mb-3 text-xs font-bold uppercase tracking-wide text-muted">
                    Alur penanganan ({s.phases.length} bagian)
                </p>
                <ol className="space-y-3 border-l-2 border-brand-200 pl-4">
                    {s.phases.map((p, i) => (
                        <li key={i} className="relative text-sm">
                            <span className="absolute -left-[21px] top-1.5 size-2.5 rounded-full bg-brand-700 ring-4 ring-canvas" />
                            <span className="block font-bold text-ink">{p.name}</span>
                            {p.teams.length > 0 && (
                                <span className="mt-0.5 block text-xs text-muted">
                                    Tim terlibat: {p.teams.map((t) => t.replace(/^(Tim|Sub Tim) /, '')).join(', ')}
                                </span>
                            )}
                        </li>
                    ))}
                </ol>
            </div>

            <Link
                href={`/layanan/${s.code}/ajukan`}
                className={buttonClass({
                    variant: s.emergency ? 'danger' : 'primary',
                    className: 'min-h-[46px] w-full rounded-xl text-sm',
                })}
            >
                {s.emergency ? 'Laporkan sekarang' : 'Ajukan layanan'} <ArrowRight className="size-4" />
            </Link>
        </div>
    );
}
