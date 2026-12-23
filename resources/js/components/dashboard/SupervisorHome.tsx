import { Link, router } from '@inertiajs/react';
import { Activity, AlertTriangle, CheckCircle2, ChevronRight, FileCheck2, Hourglass, MessageSquareWarning, Printer, Search, Siren, Timer } from 'lucide-react';
import { useMemo, useState } from 'react';
import { InquiryDialog } from '@/components/request/RequestDialogs';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Select } from '@/components/ui/form';
import { cn, tc, timeAgo } from '@/lib/utils';

/**
 * Beranda pengawas "Ringkasan layanan" (docs/16 §8 & docs/17 §1):
 * - pita khusus layanan darurat aktif;
 * - 4 kartu KPI yang dapat diklik ke daftar terfilter (md:grid-cols-4, 2x2 di HP);
 * - daftar Perlu perhatian Anda dengan penanda Belum diambil & Sudah ditegur + Tegur tim langsung ke tim tertahan;
 * - grafik Masuk vs Selesai (8 minggu desktop / 6 minggu HP) & Beban per tim (merah tertahan + klik ke filter tim).
 */

export interface SupervisorEmergency {
    id: number;
    ticket_no: string;
    title: string;
    service: string;
    opd: string;
    team: string;
    stage: string;
    submitted_at: string;
}

export interface SupervisorAttention {
    id: number;
    ticket_no: string;
    title: string;
    service: string;
    opd: string;
    team_id?: number | null;
    team: string;
    stage: string;
    assignee?: string | null;
    unassigned?: boolean;
    days_stalled: number;
    stall_limit?: number;
    has_open_inquiry?: boolean;
    last_inquiry_at?: string | null;
    can_inquire: boolean;
    inquiry_teams: { id: number; name: string }[];
}

export interface SupervisorData {
    label: string;
    active_scope: string;
    scope_options: { value: string; label: string }[];
    updated_at: string;
    emergencies?: SupervisorEmergency[];
    kpis: {
        running: number;
        done_30d: number;
        done_30d_delta?: number;
        avg_work_days: number | null;
        stalled: number;
        waiting_opd: number;
        waiting_opd_long?: number;
    };
    attention: SupervisorAttention[];
    weekly_incoming: { label: string; count: number; done?: number }[];
    team_load: { id: number; name: string; code: string; color: string; bidang?: string | null; active: number; stalled: number; waiting: number; is_mine: boolean }[];
    inquiries: { id: number; kind: string; message: string; team: string; answered: boolean; request: { id: number; ticket_no: string; title: string }; created_at: string }[];
    top_services: { name: string; count: number }[];
    recent_results: { id: number; title: string; request: { id: number; ticket_no: string; opd: string }; created_at: string }[];
}

export function SupervisorHome({ data, stalledDays }: { data: SupervisorData; stalledDays: number }) {
    const [search, setSearch] = useState('');
    const [target, setTarget] = useState<SupervisorAttention | null>(null);

    const q = search.trim().toLowerCase();
    const attention = useMemo(
        () => (q ? data.attention.filter((r) => `${r.ticket_no} ${r.title} ${r.service} ${r.opd} ${r.team} ${r.stage}`.toLowerCase().includes(q)) : data.attention),
        [data.attention, q],
    );

    const emergencies = data.emergencies ?? [];
    const maxWeekly = Math.max(1, ...data.weekly_incoming.map((w) => Math.max(w.count, w.done ?? 0)));
    const maxLoad = Math.max(1, ...data.team_load.map((t) => t.active + t.waiting));

    const scopeQuery = data.active_scope && data.active_scope !== 'all' ? `&lingkup=${encodeURIComponent(data.active_scope)}` : '';
    const filterUrl = (status: string) => `/permohonan?tab=pengawasan&status=${status}${scopeQuery}`;

    const changeScope = (value: string) => {
        router.get('/beranda', value === 'all' ? {} : { lingkup: value }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const avgLabel = data.kpis.avg_work_days === null
        ? 'Belum ada data'
        : data.kpis.avg_work_days < 1
            ? 'Rata-rata < 1 hr'
            : `Rata-rata ${data.kpis.avg_work_days} hr kerja`;
    const delta = data.kpis.done_30d_delta ?? 0;
    const doneSub = delta !== 0 ? `${avgLabel} · ${delta > 0 ? `+${delta}` : delta} vs lalu` : avgLabel;
    const waitSub = (data.kpis.waiting_opd_long ?? 0) > 0 ? `${data.kpis.waiting_opd_long} lewat 14 hari` : 'Bukan keterlambatan';

    return (
        <section className="mb-8 space-y-5 sm:space-y-6">
            {/* Pita khusus Layanan Darurat aktif (langsung tampil tanpa menunggu 3 hari) */}
            {emergencies.length > 0 && (
                <div role="alert" className="rounded-2xl border border-rose-200 bg-[#FDECEC] px-4 py-3 text-[#8A1F1F]">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-wide">
                            <Siren className="size-4" /> Layanan darurat aktif ({emergencies.length})
                        </span>
                    </div>
                    <ul className="mt-2 divide-y divide-rose-200/70">
                        {emergencies.map((em) => (
                            <li key={em.id} className="flex flex-col gap-1 py-1.5 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                                <Link href={`/permohonan/${em.id}`} className="min-w-0 flex-1 hover:underline">
                                    <span className="font-bold text-[#8A1F1F]">{em.title}</span>
                                    <span className="ml-1.5 text-xs text-[#8A1F1F]/80">
                                        {em.ticket_no} · {em.opd} · {em.team} ({em.stage})
                                    </span>
                                </Link>
                                <span className="shrink-0 text-xs font-semibold">{timeAgo(em.submitted_at)}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {/* Kepala Ringkasan layanan + pemilih lingkup + tombol cetak ringkasan rapat */}
            <div className="flex flex-col gap-2.5 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-xl font-extrabold tracking-[-0.02em] text-ink sm:text-[32px]">Ringkasan layanan</h2>
                        <Badge tone="brand">{data.label}</Badge>
                    </div>
                    <p className="mt-0.5 text-xs text-muted">Diperbarui {timeAgo(data.updated_at)} · dalam lingkup pengawasan Anda.</p>
                </div>
                <div className="flex items-center gap-2 no-print">
                    {data.scope_options.length > 1 && (
                        <div className="min-w-0 flex-1 sm:w-52 sm:flex-none">
                            <Select aria-label="Pilih lingkup pengawasan" value={data.active_scope} onChange={(e) => changeScope(e.target.value)}>
                                {data.scope_options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                            </Select>
                        </div>
                    )}
                    <Button variant="secondary" size="sm" className="hidden h-9 sm:inline-flex" onClick={() => window.print()}>
                        <Printer className="size-4" /> Cetak ringkasan
                    </Button>
                </div>
            </div>

            {/* 4 kartu angka KPI yang dapat diklik: 2x2 padat di HP (Tertahan pertama), 4 kolom mulai md */}
            <div className="grid grid-cols-2 gap-2.5 md:grid-cols-4 lg:gap-4">
                <KpiCard
                    href={filterUrl('berjalan')}
                    className="order-2 md:order-none"
                    label="Permohonan berjalan"
                    value={data.kpis.running}
                    sub="Aktif dalam lingkup"
                    tone="blue"
                />
                <KpiCard
                    href={filterUrl('selesai')}
                    className="order-3 md:order-none"
                    label="Selesai 30 hari"
                    value={data.kpis.done_30d}
                    sub={doneSub}
                    tone="green"
                />
                <KpiCard
                    href={filterUrl('tertahan')}
                    className="order-1 md:order-none"
                    label="Tertahan"
                    value={data.kpis.stalled}
                    sub={`Lewat ${stalledDays} hari kerja`}
                    tone="red"
                />
                <KpiCard
                    href={filterUrl('menunggu_opd')}
                    className="order-4 md:order-none"
                    label="Menunggu OPD"
                    value={data.kpis.waiting_opd}
                    sub={waitSub}
                    tone="amber"
                />
            </div>

            <div className="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div className="min-w-0 space-y-6">
                    {/* Perlu perhatian Anda */}
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <div className="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div>
                                <h3 className="flex items-center gap-2 text-base font-bold text-ink">
                                    <Timer className="size-4 text-[#8A1F1F]" /> Perlu perhatian Anda
                                </h3>
                                <p className="text-xs text-muted">Permohonan tertahan melewati batas langkah dalam lingkup.</p>
                            </div>
                            {data.attention.length > 0 && (
                                <label className="relative w-full sm:w-64 no-print">
                                    <span className="sr-only">Saring daftar tertahan</span>
                                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        onKeyDown={(e) => { if (e.key === 'Enter' && search.trim()) router.get(`/permohonan?tab=pengawasan&q=${encodeURIComponent(search.trim())}${scopeQuery}`); }}
                                        placeholder="Saring; Enter untuk cari semua"
                                        className="h-9 w-full rounded-xl border border-line bg-canvas pl-9 pr-3 text-xs text-ink placeholder:text-slate-400 focus:border-brand-400 focus:bg-white focus:outline-none"
                                    />
                                </label>
                            )}
                        </div>
                        {attention.length ? (
                            <>
                                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                    {attention.map((r) => (
                                        <li key={r.id} className="flex flex-col gap-2.5 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-3 sm:px-5">
                                            <AlertTriangle className="hidden size-4 shrink-0 text-[#8A1F1F] sm:block" />
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <div className="flex items-start justify-between gap-2">
                                                    <p className="line-clamp-2 text-sm font-bold text-ink sm:truncate">{r.title}</p>
                                                    <span className="shrink-0 rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold tabular-nums text-[#8A1F1F]">
                                                        {r.days_stalled} hari kerja
                                                    </span>
                                                </div>
                                                <p className="truncate text-xs text-muted">
                                                    {r.ticket_no} · {r.service} · {r.opd}
                                                </p>
                                                <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                                    <span className="font-medium text-ink">
                                                        {r.team} ({r.stage})
                                                    </span>
                                                    {r.unassigned ? (
                                                        <span className="rounded-md bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-[#8A1F1F]">
                                                            Belum diambil
                                                        </span>
                                                    ) : r.assignee ? (
                                                        <span className="text-muted">· {r.assignee}</span>
                                                    ) : null}
                                                    {r.has_open_inquiry && (
                                                        <span className="rounded-md bg-[#FCF1DC] px-1.5 py-0.5 text-[11px] font-semibold text-[#7A4A06]">
                                                            Sudah ditegur{r.last_inquiry_at ? ` · ${timeAgo(r.last_inquiry_at)}` : ''}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2 pt-0.5 sm:pt-0 no-print">
                                                <Link
                                                    href={`/permohonan/${r.id}`}
                                                    className="inline-flex min-h-[40px] flex-1 items-center justify-center rounded-xl border border-line px-3.5 text-xs font-semibold text-ink hover:bg-slate-50 sm:min-h-[32px] sm:flex-none"
                                                >
                                                    Lihat
                                                </Link>
                                                {r.can_inquire && r.inquiry_teams.length > 0 && (
                                                    <Button
                                                        variant="secondary"
                                                        size="sm"
                                                        className="min-h-[40px] flex-1 sm:min-h-[32px] sm:flex-none"
                                                        onClick={() => setTarget(r)}
                                                    >
                                                        {r.has_open_inquiry ? 'Tindak lanjuti' : 'Tegur tim'}
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                {data.kpis.stalled > data.attention.length && (
                                    <div className="border-t border-slate-100 px-5 py-3 text-right">
                                        <Link href={filterUrl('tertahan')} className="text-xs font-semibold text-brand-700 hover:underline">
                                            Lihat semua {data.kpis.stalled} permohonan tertahan →
                                        </Link>
                                    </div>
                                )}
                            </>
                        ) : (
                            <p className="border-t border-slate-100 px-5 py-6 text-sm text-muted">
                                {q ? 'Tidak ada permohonan tertahan yang cocok.' : 'Semua permohonan dalam lingkup bergerak.'}
                            </p>
                        )}
                    </Card>

                    {/* Dua grafik: Masuk vs Selesai per minggu & Beban per tim */}
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2">
                        <Card className="rounded-2xl border border-line shadow-none ring-0">
                            <CardHeader
                                title="Masuk vs selesai per minggu"
                                description="Perbandingan tren antrean."
                                action={
                                    <div className="flex items-center gap-3 text-[11px] font-medium text-muted">
                                        <span className="inline-flex items-center gap-1"><span className="size-2 rounded-full bg-blue-500" />Masuk</span>
                                        <span className="inline-flex items-center gap-1"><span className="size-2 rounded-full bg-emerald-500" />Selesai</span>
                                    </div>
                                }
                            />
                            <div className="flex h-44 items-end gap-2 px-4 pb-5 sm:px-5">
                                {data.weekly_incoming.map((w, idx) => {
                                    const done = w.done ?? 0;
                                    const inPct = w.count > 0 ? Math.max(8, (w.count / maxWeekly) * 100) : 0;
                                    const donePct = done > 0 ? Math.max(8, (done / maxWeekly) * 100) : 0;
                                    return (
                                        <div
                                            key={w.label}
                                            className={cn(
                                                'flex min-w-0 flex-1 flex-col items-center gap-1.5',
                                                idx < 2 && 'hidden sm:flex',
                                            )}
                                        >
                                            <span className="text-[10px] font-bold tabular-nums text-blue-700">
                                                {w.count}
                                                <span className="font-semibold text-emerald-600">/{done}</span>
                                            </span>
                                            <div className="flex h-24 w-full items-end gap-0.5 rounded-lg bg-canvas p-1">
                                                <div
                                                    title={`Masuk: ${w.count}`}
                                                    className={cn('flex-1 rounded-sm transition-all', w.count > 0 ? 'bg-blue-500' : 'bg-slate-200')}
                                                    style={{ height: w.count > 0 ? `${inPct}%` : '2px' }}
                                                />
                                                <div
                                                    title={`Selesai: ${done}`}
                                                    className={cn('flex-1 rounded-sm transition-all', done > 0 ? 'bg-emerald-500' : 'bg-slate-200')}
                                                    style={{ height: done > 0 ? `${donePct}%` : '2px' }}
                                                />
                                            </div>
                                            <span className="truncate text-[10px] text-muted">{w.label}</span>
                                        </div>
                                    );
                                })}
                            </div>
                        </Card>

                        <Card className="rounded-2xl border border-line shadow-none ring-0">
                            <CardHeader title="Beban per tim" description="Klik tim untuk melihat daftar permohonannya." />
                            <div className="space-y-2 px-4 pb-5 sm:px-5">
                                {data.team_load.map((t) => {
                                    const normalActive = Math.max(0, t.active - t.stalled);
                                    return (
                                        <Link
                                            key={t.id}
                                            href={`/permohonan?tab=pengawasan&team=${t.id}`}
                                            className="group block space-y-1.5 rounded-xl px-2 py-1.5 transition hover:bg-canvas"
                                        >
                                            <div className="flex items-center justify-between gap-2 text-xs">
                                                <span className="flex min-w-0 items-center gap-1.5">
                                                    <span className="truncate font-semibold text-ink group-hover:text-brand-700">
                                                        {t.name.replace(/^Tim /, '')}
                                                    </span>
                                                    {t.is_mine && <Badge tone="gold">Tim Anda</Badge>}
                                                </span>
                                                <span className="shrink-0 tabular-nums text-muted">
                                                    {t.active} aktif
                                                    {t.stalled > 0 && <b className="ml-1 text-[#8A1F1F]">· {t.stalled} tertahan</b>}
                                                </span>
                                            </div>
                                            <div className="flex h-2 overflow-hidden rounded-full bg-slate-100">
                                                {t.stalled > 0 && <div className="bg-[#C83737]" style={{ width: `${(t.stalled / maxLoad) * 100}%` }} />}
                                                {normalActive > 0 && <div className="bg-blue-500" style={{ width: `${(normalActive / maxLoad) * 100}%` }} />}
                                                {t.waiting > 0 && <div className="bg-slate-300" style={{ width: `${(t.waiting / maxLoad) * 100}%` }} />}
                                            </div>
                                        </Link>
                                    );
                                })}
                                <p className="flex flex-wrap gap-x-3 gap-y-1 px-2 pt-1 text-[11px] text-muted">
                                    <span className="inline-flex items-center gap-1"><span className="size-2 rounded-full bg-[#C83737]" /> Tertahan</span>
                                    <span className="inline-flex items-center gap-1"><span className="size-2 rounded-full bg-blue-500" /> Aktif normal</span>
                                    <span className="inline-flex items-center gap-1"><span className="size-2 rounded-full bg-slate-300" /> Akan datang</span>
                                </p>
                            </div>
                        </Card>
                    </div>

                    <Slot name="dashboard.supervisor.bottom" />
                </div>

                {/* Kolom kanan: Pertanyaan/teguran, Layanan terbanyak, Hasil akhir terbaru, slot modul */}
                <aside className="space-y-6">
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader title={<span className="flex items-center gap-2"><MessageSquareWarning className="size-4 text-amber-600" /> Pertanyaan & teguran Anda</span>} />
                        {data.inquiries.length ? (
                            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                {data.inquiries.map((inq) => (
                                    <li key={inq.id}>
                                        <Link href={`/permohonan/${inq.request.id}`} className="block px-5 py-3 hover:bg-slate-50">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="truncate text-[11px] font-bold text-ink">{inq.request.ticket_no} · {inq.team}</span>
                                                <span className={cn('shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold', inq.answered ? 'bg-[#E2F4EE] text-[#0B5B46]' : 'bg-[#FCF1DC] text-[#7A4A06]')}>
                                                    {inq.answered ? 'Dijawab' : 'Menunggu'}
                                                </span>
                                            </div>
                                            <p className="mt-1 line-clamp-2 text-xs text-muted">{inq.message}</p>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="px-5 pb-5 text-sm text-muted">Belum ada pertanyaan atau teguran dalam lingkup ini.</p>
                        )}
                    </Card>

                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader title="Layanan paling banyak diminta" description="30 hari terakhir dalam lingkup." />
                        {data.top_services.length ? (
                            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                {data.top_services.map((s) => (
                                    <li key={s.name} className="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
                                        <span className="truncate text-ink">{s.name}</span>
                                        <span className="shrink-0 font-bold tabular-nums text-brand-700">{s.count}</span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="px-5 pb-5 text-sm text-muted">Belum ada pengajuan 30 hari terakhir.</p>
                        )}
                    </Card>

                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader title={<span className="flex items-center gap-2"><FileCheck2 className="size-4 text-[#0B5B46]" /> Hasil akhir terbaru</span>} />
                        {data.recent_results.length ? (
                            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                {data.recent_results.map((res) => (
                                    <li key={res.id}>
                                        <Link href={`/permohonan/${res.request.id}`} className="block px-5 py-3 hover:bg-slate-50">
                                            <p className="truncate text-sm font-medium text-ink">{res.title}</p>
                                            <p className="mt-0.5 text-xs text-muted">{res.request.ticket_no} · {res.request.opd} · {timeAgo(res.created_at)}</p>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="px-5 pb-5 text-sm text-muted">Belum ada hasil akhir diterbitkan.</p>
                        )}
                    </Card>

                    <Slot name="dashboard.supervisor.aside" />
                </aside>
            </div>

            {target && (
                <InquiryDialog
                    id={target.id}
                    teams={target.inquiry_teams}
                    defaultKind="teguran"
                    defaultTeamId={target.team_id}
                    onClose={() => setTarget(null)}
                />
            )}
        </section>
    );
}

function KpiCard({ href, label, value, sub, tone, className }: {
    href: string;
    label: string;
    value: number;
    sub: string;
    tone: 'blue' | 'green' | 'red' | 'amber';
    className?: string;
}) {
    const styles = {
        blue: { badge: 'bg-[#E7EEFB] text-[#1F3E85]', icon: Activity, alertBg: '' },
        green: { badge: 'bg-[#E2F4EE] text-[#0B5B46]', icon: CheckCircle2, alertBg: '' },
        red: { badge: 'bg-[#FDECEC] text-[#8A1F1F]', icon: AlertTriangle, alertBg: value > 0 ? 'border-rose-200 bg-[#FFF8F8]' : '' },
        amber: { badge: 'bg-[#FCF1DC] text-[#7A4A06]', icon: Hourglass, alertBg: '' },
    }[tone];
    const IconComp = styles.icon;
    return (
        <Link
            href={href}
            className={cn(
                'group block rounded-2xl border border-line bg-white p-3 transition hover:border-brand-300 hover:shadow-soft active:scale-[0.98] sm:p-4',
                styles.alertBg,
                className,
            )}
        >
            <div className="flex items-center justify-between gap-1.5">
                <span className="truncate text-[11px] font-semibold text-muted sm:text-xs">{label}</span>
                <span className={cn('flex size-6 shrink-0 items-center justify-center rounded-lg sm:size-7', styles.badge)}>
                    <IconComp className="size-3.5 sm:size-4" />
                </span>
            </div>
            <p className={cn('mt-1.5 text-xl font-extrabold tabular-nums sm:mt-2 sm:text-3xl', tone === 'red' && value > 0 ? 'text-[#8A1F1F]' : 'text-ink')}>
                {value}
            </p>
            <div className="mt-0.5 flex items-center justify-between gap-1 sm:mt-1">
                <p className="truncate text-[11px] text-muted sm:text-xs">{sub}</p>
                <ChevronRight className="size-3.5 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-brand-700" />
            </div>
        </Link>
    );
}
