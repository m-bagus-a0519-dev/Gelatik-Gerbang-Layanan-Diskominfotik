import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, History, Inbox, Megaphone, Search, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { FeaturedTiles, type FeaturedServiceItem } from '@/components/FeaturedTiles';
import { Icon } from '@/components/icons';
import { NotificationPromptCard } from '@/components/pwa/NotificationGate';
import { Tapis } from '@/components/Tapis';
import { Badge } from '@/components/ui/badge';
import { buttonClass } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/misc';
import PortalLayout from '@/layouts/PortalLayout';
import { cn, firstName, timeAgo } from '@/lib/utils';
import type { RequestSummary, SharedProps } from '@/types';

/**
 * Beranda OPD (docs/07, docs/16 §3a & §9a):
 * - Desktop: hero navy + cari + Menunggu Anda → Layanan unggulan (opsional) → Permohonan berjalan & Ajukan layanan → Terakhir Anda ajukan.
 * - HP (≤768px): tanpa hero navy. Sapaan ringkas → Menunggu Anda (tombol Isi) → Permohonan berjalan (2–3 + Semua)
 *   → Ajukan cepat (ubin 2 kolom layanan unggulan, opsional) → Terakhir Anda ajukan.
 */

interface Ask { title: string; team: string | null; since: string }
interface FeaturedSettings { show_desktop: boolean; show_mobile: boolean; fallback: 'popular' | 'category' }
interface Props {
    stats: { active: number; action: number; done: number };
    needAction: (RequestSummary & { asks?: Ask[] })[];
    recent: (RequestSummary & { estimate?: string | null })[];
    /** Selesai dalam dua minggu terakhir. */
    finished?: (RequestSummary & { completed_at?: string | null })[];
    services: FeaturedServiceItem[];
    featured?: FeaturedServiceItem[];
    featuredSettings?: FeaturedSettings;
    lastRequested?: { code: string; name: string } | null;
    /** Titipan dari bot yang sudah ditautkan ke akun ini dan belum dikirim. */
    intakes?: { id: number; ticket: string; service: string; url: string }[];
    announcements: { id: number; title: string; sender: string; kind: string; kind_label: string; starts_on: string | null; ends_on: string | null; pending_ack: boolean }[];
}

const greeting = () => {
    const h = new Date().getHours();
    return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
};

export default function OpdDashboard({
    stats,
    needAction,
    recent,
    finished = [],
    services,
    featured = [],
    featuredSettings = { show_desktop: true, show_mobile: true, fallback: 'popular' },
    lastRequested = null,
    intakes = [],
    announcements = [],
}: Props) {
    const user = usePage<SharedProps>().props.auth!.user;
    const [q, setQ] = useState('');
    const running = recent.filter((r) => !['selesai', 'ditolak', 'dibatalkan', 'tidak_dilanjutkan', 'draft'].includes(r.status));
    const first = needAction[0];
    const ask = first?.asks?.[0];
    const search = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/layanan', q ? { q } : {});
    };

    // Hero navy hanya tampil di desktop (dihapus di ≤768px sesuai docs/16 §9a).
    const hero = (
        <section className="relative hidden overflow-hidden bg-brand-900 md:block">
            <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
            <div className="pointer-events-none absolute inset-0 bg-gradient-to-r from-brand-900 via-brand-900/90 to-brand-900/75" />
            <div className="relative mx-auto grid max-w-6xl gap-6 px-6 py-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)] lg:items-center">
                <div>
                    <p className="text-sm text-brand-200">{greeting()}, {firstName(user.name)} · {user.opd?.short || user.opd?.name}</p>
                    <h1 className="mt-1.5 text-3xl font-extrabold tracking-[-0.02em] text-white">Layanan apa yang Anda butuhkan?</h1>
                    <form onSubmit={search} className="mt-5 flex max-w-lg gap-2">
                        <label className="relative flex-1">
                            <span className="sr-only">Cari layanan</span>
                            <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Cari layanan: aplikasi, subdomain, data..."
                                className="h-11 w-full rounded-xl bg-white pl-10 pr-4 text-sm text-ink placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-gold-400"
                            />
                        </label>
                        <button type="submit" className="h-11 rounded-xl bg-gold-400 px-5 text-sm font-bold text-brand-950 hover:bg-gold-300">Cari</button>
                    </form>
                    <p className="mt-4 flex flex-wrap gap-x-4 text-xs text-brand-200">
                        <span><b className="font-bold text-white">{stats.active}</b> berjalan</span>
                        <span><b className="font-bold text-gold-300">{stats.action}</b> menunggu Anda</span>
                        <span><b className="font-bold text-white">{stats.done}</b> selesai</span>
                    </p>
                </div>

                <div className="rounded-2xl bg-white/10 p-5 text-white ring-1 ring-white/15 backdrop-blur">
                    {first ? (
                        <>
                            <span className="inline-flex rounded-full bg-gold-400 px-2.5 py-0.5 text-[11px] font-extrabold text-brand-950">
                                Menunggu Anda ({needAction.length})
                            </span>
                            <p className="mt-2.5 text-base font-bold leading-snug">{first.title}</p>
                            <p className="mt-1 text-xs text-brand-200">
                                {first.ticket_no}{ask ? ` · ${ask.team ?? 'Tim'}: ${ask.title} (${timeAgo(ask.since)})` : ''}
                            </p>
                            <Link href={`/permohonan/${first.id}`} className="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-gold-400 px-4 py-2 text-xs font-bold text-brand-950 hover:bg-gold-300">
                                Isi sekarang <ArrowRight className="size-3.5" />
                            </Link>
                        </>
                    ) : (
                        <>
                            <p className="text-xs font-semibold text-gold-300">Semua beres</p>
                            <p className="mt-1.5 text-base font-bold">Tidak ada formulir yang menunggu Anda sekarang.</p>
                            <Link href="/layanan" className="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-4 py-2 text-xs font-bold text-white hover:bg-white/20">
                                Lihat katalog layanan <ArrowRight className="size-3.5" />
                            </Link>
                        </>
                    )}
                </div>
            </div>
        </section>
    );

    return (
        <PortalLayout title="Beranda" active="beranda" hero={hero}>
            {/* Sapaan satu baris kecil khusus HP */}
            <p className="mb-3 text-xs font-medium text-muted md:hidden">
                {greeting()}, <b className="text-ink">{firstName(user.name)}</b> · {user.opd?.short || user.opd?.name}
            </p>

            {intakes.map((i) => (
                <Link key={i.id} href={i.url} className="mb-4 flex items-center justify-between gap-3 rounded-2xl bg-brand-50 px-4 py-3 text-sm text-brand-900 ring-1 ring-brand-200 hover:bg-brand-100">
                    <span><b className="font-semibold">Berkas {i.service} dari bot siap dilanjutkan.</b> Isinya sudah masuk ke formulir. Periksa, lalu kirim.</span>
                    <span className="shrink-0 font-semibold">Buka</span>
                </Link>
            ))}
            {user.opd_level === 'unverified' && (
                <p className="mb-4 rounded-2xl border border-amber-200 bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">
                    <b className="font-semibold">Akun Anda belum terverifikasi.</b> Anda tetap bisa mengajukan layanan. Akun terverifikasi otomatis setelah permohonan pertama Anda selesai.
                </p>
            )}

            {/* Kartu notifikasi di desktop (di HP sudah tampil lewat satu pita prioritas di PwaStatusBars) */}
            <div className="hidden md:block">
                <NotificationPromptCard
                    title="Aktifkan notifikasi"
                    description="Agar Anda langsung tahu saat tim meminta data, berkas dikembalikan, atau hasil akhir terbit."
                />
            </div>

            {/* Kartu ringkas Menunggu Anda khusus HP (docs/16 §9a) */}
            {first && (
                <div className="mb-4 flex items-center gap-3 rounded-2xl border border-amber-200 bg-[#FCF1DC] p-3.5 md:hidden">
                    <div className="min-w-0 flex-1">
                        <p className="text-[11px] font-bold text-[#7A4A06]">Menunggu Anda ({needAction.length})</p>
                        <p className="truncate text-sm font-bold text-ink">{first.title}</p>
                        <p className="truncate text-xs text-muted">{ask ? `${ask.team ?? 'Tim'}: ${ask.title}` : first.ticket_no}</p>
                    </div>
                    <Link href={`/permohonan/${first.id}`} className="shrink-0 rounded-xl bg-brand-900 px-3.5 py-2 text-xs font-bold text-gold-400">
                        Isi
                    </Link>
                </div>
            )}

            {/* Pemberitahuan dinas (jika ada yang butuh konfirmasi) */}
            {announcements.length > 0 && (
                <div className="mb-5 space-y-2">
                    {announcements.slice(0, 2).map((a) => (
                        <Link key={a.id} href={`/pemberitahuan/${a.id}`} className="flex items-center gap-3 rounded-2xl border border-line bg-white px-4 py-3 hover:border-brand-300">
                            <Megaphone className="size-4 shrink-0 text-brand-700" />
                            <span className="min-w-0 flex-1 truncate text-xs font-semibold text-ink sm:text-sm">{a.title}</span>
                            {a.pending_ack && <Badge tone="amber">Perlu konfirmasi</Badge>}
                        </Link>
                    ))}
                </div>
            )}

            {/* Permohonan berjalan (di HP 2–3 teratas + Semua) */}
            <div className="mb-6 grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2">
                <Card className="rounded-2xl border border-line shadow-none ring-0">
                    <CardHeader
                        title="Permohonan berjalan"
                        action={<Link href="/permohonan" className="text-xs font-bold text-brand-700 hover:underline sm:text-sm">Semua</Link>}
                    />
                    {running.length ? (
                        <ul className="divide-y divide-slate-100 border-t border-slate-100">
                            {running.slice(0, 3).map((r) => <Running key={r.id} r={r} />)}
                        </ul>
                    ) : (
                        <EmptyState icon={<Inbox />} title="Belum ada permohonan berjalan">Pilih layanan untuk mulai mengajukan.</EmptyState>
                    )}
                    {finished.length > 0 && (
                        <div className="border-t border-slate-100">
                            <p className="px-4 pt-3 text-xs font-semibold text-muted sm:px-5">Baru selesai</p>
                            <ul>
                                {finished.map((r) => (
                                    <li key={r.id}>
                                        <Link href={`/permohonan/${r.id}`} className="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-slate-50 sm:px-5">
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-semibold text-ink">{r.title}</span>
                                                <span className="block truncate text-xs text-muted">{r.service.name} · selesai {timeAgo(r.completed_at)}</span>
                                            </span>
                                            <span className="shrink-0 text-xs font-bold text-brand-700">Lihat hasil</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </Card>

                {/* Desktop: daftar Ajukan layanan cepat */}
                <Card className="hidden rounded-2xl border border-line shadow-none ring-0 md:block">
                    <CardHeader title="Ajukan layanan" action={<Link href="/layanan" className="text-sm font-medium text-brand-700 hover:underline">Katalog lengkap</Link>} />
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-2.5 border-t border-slate-100 p-4 sm:grid-cols-2">
                        {services.slice(0, 6).map((s) => (
                            <Link key={s.id} href={`/layanan/${s.code}/ajukan`} className="group flex items-start gap-3 rounded-xl p-3 ring-1 ring-slate-200 transition hover:ring-brand-300">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-800"><Icon name={s.icon} className="size-[18px]" /></span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-xs text-slate-500">{s.category}</span>
                                    <span className="block text-sm font-semibold text-slate-800">{s.name}</span>
                                </span>
                                <ArrowUpRight className="size-4 shrink-0 text-slate-300 group-hover:text-brand-700" />
                            </Link>
                        ))}
                    </div>
                </Card>
            </div>

            {/* Layanan unggulan / Ajukan cepat (opsional per desktop & HP sesuai pengaturan admin) */}
            {featured.length > 0 && (featuredSettings.show_mobile || featuredSettings.show_desktop) && (
                <section
                    data-featured-section
                    className={cn(
                        'mb-6',
                        !featuredSettings.show_mobile && 'hidden',
                        featuredSettings.show_desktop ? 'md:block' : 'md:hidden',
                    )}
                >
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <h2 className="flex items-center gap-2 text-base font-extrabold text-ink">
                            <Sparkles className="size-4 text-gold-500" />
                            <span className="md:hidden">Ajukan cepat</span>
                            <span className="hidden md:inline">Layanan unggulan</span>
                        </h2>
                        <Link href="/layanan" className="text-xs font-bold text-brand-700 hover:underline">
                            Semua layanan
                        </Link>
                    </div>
                    <FeaturedTiles items={featured} linkPrefix="/layanan" desktopCols={3} />
                </section>
            )}

            {/* Baris kecil "Terakhir Anda ajukan" (hanya layanan OPD ini, docs/16 §3a & §9a) */}
            {lastRequested && (
                <div className="flex items-center justify-between gap-3 rounded-2xl border border-line bg-white px-4 py-3 text-xs">
                    <span className="flex min-w-0 items-center gap-2 text-muted">
                        <History className="size-4 shrink-0 text-brand-700" />
                        <span className="truncate">Terakhir Anda ajukan: <b className="text-ink">{lastRequested.name}</b></span>
                    </span>
                    <Link href={`/layanan/${lastRequested.code}/ajukan`} className={buttonClass({ variant: 'secondary', size: 'sm' })}>
                        Ajukan lagi
                    </Link>
                </div>
            )}
        </PortalLayout>
    );
}

/** Satu permohonan berjalan: batang kemajuan dan satu kalimat posisi (siapa sedang mengerjakan apa). */
function Running({ r }: { r: RequestSummary & { estimate?: string | null } }) {
    const now = r.active_stages[0];
    const where = r.status === 'perbaikan' || r.status === 'jeda' || r.display_status === 'menunggu_opd' ? 'Menunggu Anda' : now ? `${now.team}: ${now.name}` : r.status_label;
    return (
        <li>
            <Link href={`/permohonan/${r.id}`} className="block px-4 py-3 hover:bg-slate-50 sm:px-5 sm:py-3.5">
                <span className="flex items-baseline justify-between gap-3">
                    <span className="truncate text-sm font-semibold text-ink">{r.title}</span>
                    <span className="shrink-0 text-[11px] tabular-nums text-muted">{r.ticket_no}</span>
                </span>
                <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={r.progress} aria-valuemin={0} aria-valuemax={100} aria-label="Kemajuan">
                    <span className="block h-full rounded-full bg-[#0B5B46]" style={{ width: `${Math.max(4, r.progress)}%` }} />
                </span>
                <span className="mt-1.5 block truncate text-xs text-muted">{r.service.name} · {where}</span>
                {r.estimate && <span className="mt-0.5 block text-xs font-medium text-brand-700">{r.estimate}</span>}
            </Link>
        </li>
    );
}
