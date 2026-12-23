import { Link } from '@inertiajs/react';
import { Clock, Search, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { buttonClass } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { cn, timeAgo } from '@/lib/utils';

/**
 * Beranda koordinator "Papan Tim {nama}" (docs/16 §7):
 * kotak cari klien, papan 4 kolom (Siap dikerjakan, Sedang dikerjakan, Menunggu OPD, Perlu keputusan Anda),
 * kolom kanan: Beban anggota (oranye bila ≥4 langkah), Waktu penyelesaian 30 hari, dan slot modul.
 */

export interface BoardStage {
    id: number;
    name: string;
    team: string;
    status: string;
    assignee?: string | null;
    designated: string[];
    request: { id: number; ticket_no: string; title: string; opd: string; service: string };
    since: string;
    stalled: boolean;
}

export interface BoardDecision {
    id: string;
    kind: string;
    tone: 'danger' | 'warning';
    title: string;
    sub: string;
    href: string;
}

export interface CoordinatorBoardData {
    id: number;
    name: string;
    code: string;
    color: string;
    subteam_count: number;
    active_count: number;
    columns: {
        ready: BoardStage[];
        in_progress: BoardStage[];
        waiting_opd: BoardStage[];
        decisions: BoardDecision[];
    };
    member_load: { id: number; name: string; active: number; overloaded: boolean }[];
    avg_completion_days: number | null;
    done_30d: number;
}

export function CoordinatorBoard({ board }: { board: CoordinatorBoardData }) {
    const [search, setSearch] = useState('');
    const q = search.trim().toLowerCase();

    const filterStages = (list: BoardStage[]) =>
        q
            ? list.filter((s) =>
                  `${s.request.ticket_no} ${s.request.title} ${s.request.opd} ${s.name} ${s.assignee ?? ''} ${s.designated.join(' ')}`.toLowerCase().includes(q),
              )
            : list;

    const ready = useMemo(() => filterStages(board.columns.ready), [board.columns.ready, q]);
    const inProgress = useMemo(() => filterStages(board.columns.in_progress), [board.columns.in_progress, q]);
    const waitingOpd = useMemo(() => filterStages(board.columns.waiting_opd), [board.columns.waiting_opd, q]);
    const decisions = useMemo(
        () => (q ? board.columns.decisions.filter((d) => `${d.title} ${d.sub} ${d.kind}`.toLowerCase().includes(q)) : board.columns.decisions),
        [board.columns.decisions, q],
    );

    const maxLoad = Math.max(4, ...board.member_load.map((m) => m.active));

    return (
        <section className="mb-8 space-y-5">
            {/* Kepala Papan Tim */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 className="text-xl font-extrabold tracking-[-0.02em] text-ink sm:text-2xl">Papan {board.name}</h2>
                    <p className="mt-0.5 text-sm text-muted">
                        {board.subteam_count > 0 ? `${board.subteam_count} sub-tim · ` : ''}
                        {board.active_count} langkah aktif
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link href="/tim" className={buttonClass({ variant: 'secondary', size: 'sm' })}>
                        <Users className="size-4" /> Tunjuk anggota
                    </Link>
                    <Link href="/permohonan?tab=tim" className={buttonClass({ variant: 'primary', size: 'sm' })}>
                        Lihat semua permohonan
                    </Link>
                </div>
            </div>

            {/* Kotak cari di atas papan */}
            <label className="relative block max-w-md">
                <span className="sr-only">Cari di papan tim: tiket, aplikasi, anggota</span>
                <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari di papan tim: tiket, aplikasi, anggota"
                    className="h-10 w-full rounded-xl border border-line bg-white pl-10 pr-3 text-sm text-ink placeholder:text-slate-400 focus:border-brand-400 focus:outline-none"
                />
            </label>

            <div className="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                {/* Papan 4 kolom */}
                <div className="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2 2xl:grid-cols-4">
                    <StageColumn title="Siap dikerjakan" count={ready.length} tone="bg-[#E2F4EE] text-[#0B5B46]" items={ready} />
                    <StageColumn title="Sedang dikerjakan" count={inProgress.length} tone="bg-[#E7EEFB] text-[#1F3E85]" items={inProgress} showPerson />
                    <StageColumn title="Menunggu OPD" count={waitingOpd.length} tone="bg-[#FCF1DC] text-[#7A4A06]" items={waitingOpd} />
                    <div className="flex flex-col rounded-2xl border border-line bg-white p-3.5">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <h3 className="text-xs font-bold text-ink">Perlu keputusan Anda</h3>
                            <span className="rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold text-[#8A1F1F]">{decisions.length}</span>
                        </div>
                        {decisions.length ? (
                            <div className="space-y-2.5">
                                {decisions.map((d) => (
                                    <Link key={d.id} href={d.href} className="block rounded-xl border border-line bg-canvas p-3 transition hover:border-brand-300">
                                        <span className={cn('inline-block rounded px-1.5 py-0.5 text-[10px] font-bold', d.tone === 'danger' ? 'bg-[#FDECEC] text-[#8A1F1F]' : 'bg-[#FCF1DC] text-[#7A4A06]')}>
                                            {d.kind}
                                        </span>
                                        <p className="mt-1.5 line-clamp-2 text-xs font-bold text-ink">{d.title}</p>
                                        <p className="mt-0.5 line-clamp-2 text-[11px] text-muted">{d.sub}</p>
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <p className="py-6 text-center text-xs text-muted">Tidak ada keputusan tertunda.</p>
                        )}
                    </div>
                </div>

                {/* Kolom kanan: Beban anggota, Waktu penyelesaian tim, slot modul */}
                <aside className="space-y-5">
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader title="Beban anggota" description="Langkah aktif per orang. Oranye bila ≥ 4 langkah." />
                        <div className="space-y-3 px-5 pb-5">
                            {board.member_load.length ? (
                                board.member_load.map((m) => (
                                    <div key={m.id} className="space-y-1">
                                        <div className="flex items-center justify-between gap-2 text-xs">
                                            <span className="truncate font-medium text-ink">{m.name}</span>
                                            <span className={cn('shrink-0 font-bold tabular-nums', m.overloaded ? 'text-[#7A4A06]' : 'text-muted')}>
                                                {m.active} langkah
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                                            <div
                                                className={cn('h-full rounded-full', m.overloaded ? 'bg-amber-500' : 'bg-brand-600')}
                                                style={{ width: `${Math.min(100, (m.active / maxLoad) * 100)}%` }}
                                            />
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <p className="text-xs text-muted">Belum ada anggota aktif di tim ini.</p>
                            )}
                        </div>
                    </Card>

                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader title={<span className="flex items-center gap-2"><Clock className="size-4 text-brand-700" /> Waktu penyelesaian tim</span>} description="Rata-rata 30 hari terakhir (tanpa waktu menunggu OPD)." />
                        <div className="flex items-baseline justify-between px-5 pb-5">
                            <span className="text-2xl font-extrabold tabular-nums text-ink">
                                {board.avg_completion_days !== null ? `${board.avg_completion_days} hari` : '—'}
                            </span>
                            <Badge tone="slate">{board.done_30d} selesai</Badge>
                        </div>
                    </Card>

                    <Slot name="dashboard.coordinator.aside" />
                </aside>
            </div>
        </section>
    );
}

function StageColumn({ title, count, tone, items, showPerson }: { title: string; count: number; tone: string; items: BoardStage[]; showPerson?: boolean }) {
    return (
        <div className="flex flex-col rounded-2xl border border-line bg-white p-3.5">
            <div className="mb-3 flex items-center justify-between gap-2">
                <h3 className="text-xs font-bold text-ink">{title}</h3>
                <span className={cn('rounded-full px-2 py-0.5 text-[11px] font-bold', tone)}>{count}</span>
            </div>
            {items.length ? (
                <div className="space-y-2.5">
                    {items.map((s) => (
                        <Link key={s.id} href={`/permohonan/${s.request.id}`} className="block rounded-xl border border-line bg-canvas p-3 transition hover:border-brand-300">
                            <p className="text-[11px] font-semibold tabular-nums text-muted">{s.request.ticket_no} · {s.request.opd}</p>
                            <p className="mt-0.5 line-clamp-2 text-xs font-bold text-ink">{s.name} — {s.request.title}</p>
                            {showPerson && (s.assignee || s.designated.length > 0) && (
                                <p className="mt-1 truncate text-[11px] text-brand-700">
                                    {s.assignee ?? `Ditunjuk: ${s.designated.join(', ')}`}
                                </p>
                            )}
                            <p className="mt-1 text-[10px] text-slate-400">{timeAgo(s.since)}</p>
                        </Link>
                    ))}
                </div>
            ) : (
                <p className="py-6 text-center text-xs text-muted">Kosong.</p>
            )}
        </div>
    );
}
