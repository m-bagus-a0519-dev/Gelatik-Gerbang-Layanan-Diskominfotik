import { Link } from '@inertiajs/react';
import { ArrowRight, CalendarClock, CheckCircle2, ClipboardList, Hourglass, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { StageItem, type StageRow } from '@/components/dashboard/StageItem';
import { Slot } from '@/components/Slot';
import { Tapis } from '@/components/Tapis';
import { Card, CardHeader } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/misc';
import { cn, timeAgo } from '@/lib/utils';

/**
 * Beranda anggota tim yang ringkas tanpa duplikasi (docs/17 §3):
 * - Kartu sorotan "Tugas berikutnya" menampilkan item #1 paling mendesak;
 * - Jika total tugas > 1, "Antrean lainnya" hanya menampilkan item #2 dst. (kotak cari muncul bila ≥5 item);
 * - Kartu "Minggu ini" dihapus karena menduplikasi antrean;
 * - Informasi sekunder ("Segera giliran Anda", "Menunggu pihak lain") ringkas dan tidak memakan ruang saat kosong;
 * - "Kontribusi Anda bulan ini" tampil sebagai satu strip ringkas di bawah.
 */

export interface MemberData {
    teams: string[];
    totalTodo: number;
    nextTask: { kind: string; tag: string; title: string; sub: string; href: string; cta: string } | null;
    nextTaskKey?: string | null;
    inquiries: { id: number; kind: string; message: string; from: string; team: string; request: { id: number; ticket_no: string; title: string }; created_at: string }[];
    queue: StageRow[];
    waitingOpd: StageRow[];
    upcoming: (StageRow & { estimate?: { steps_ahead: number; estimate_days: number | null; label: string } })[];
    thisWeek?: { label: string; title: string; href: string; urgent: boolean }[];
    contribution: { done_month: number; avg_days: number | null };
}

export function MemberHome({ data }: { data: MemberData }) {
    const [search, setSearch] = useState('');
    const multiTeam = data.teams.length > 1;

    // Kecualikan item yang sudah tampil di kartu sorotan "Tugas berikutnya" agar tidak duplikat.
    const restInquiries = useMemo(
        () => data.inquiries.filter((x) => `inq-${x.id}` !== data.nextTaskKey),
        [data.inquiries, data.nextTaskKey],
    );
    const restQueue = useMemo(
        () => data.queue.filter((s) => `stage-${s.id}` !== data.nextTaskKey),
        [data.queue, data.nextTaskKey],
    );
    const totalRest = restInquiries.length + restQueue.length;

    const q = search.trim().toLowerCase();
    const filteredInquiries = useMemo(
        () => (q ? restInquiries.filter((x) => `${x.request.ticket_no} ${x.request.title} ${x.message} ${x.from}`.toLowerCase().includes(q)) : restInquiries),
        [restInquiries, q],
    );
    const filteredQueue = useMemo(
        () => (q ? restQueue.filter((s) => `${s.request.ticket_no} ${s.request.title} ${s.request.opd} ${s.name} ${s.team}`.toLowerCase().includes(q)) : restQueue),
        [restQueue, q],
    );

    const avgLabel = data.contribution.avg_days === null
        ? null
        : data.contribution.avg_days < 1
            ? '< 1 hari'
            : `${data.contribution.avg_days} hari`;

    return (
        <section className="mb-8 grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div className="min-w-0 space-y-5">
                {/* 1. Kartu sorotan "Tugas berikutnya" berlatar tapis navy */}
                {data.nextTask ? (
                    <div className="relative overflow-hidden rounded-2xl bg-brand-900 p-5 text-white sm:p-6">
                        <Tapis className="pointer-events-none absolute inset-0 text-gold-400" opacity={0.13} />
                        <div className="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="min-w-0">
                                <span className="inline-flex items-center rounded-full bg-white/12 px-2.5 py-0.5 text-xs font-semibold text-gold-300">
                                    Tugas berikutnya · {data.nextTask.tag}
                                </span>
                                <h2 className="mt-2 text-lg font-extrabold tracking-tight text-white sm:text-xl">{data.nextTask.title}</h2>
                                <p className="mt-1 truncate text-sm text-brand-200">{data.nextTask.sub}</p>
                            </div>
                            <Link
                                href={data.nextTask.href}
                                className="inline-flex min-h-[44px] shrink-0 items-center justify-center gap-2 rounded-xl bg-gold-400 px-5 py-2.5 text-sm font-bold text-brand-950 transition hover:bg-gold-300"
                            >
                                {data.nextTask.cta} <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </div>
                ) : (
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <EmptyState icon={<ClipboardList />} title="Antrean kosong">
                            Tugas baru muncul di sini saat langkah sebelumnya selesai.
                        </EmptyState>
                    </Card>
                )}

                {/* 2. Antrean lainnya — hanya tampil bila ada tugas ke-2 dst. (tanpa duplikasi) */}
                {totalRest > 0 && (
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <div className="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div>
                                <h2 className="text-base font-bold text-ink">Antrean lainnya ({totalRest})</h2>
                                <p className="text-xs text-muted">Diurutkan dari yang paling mendesak.</p>
                            </div>
                            {totalRest >= 5 && (
                                <label className="relative w-full sm:w-64">
                                    <span className="sr-only">Cari di antrean</span>
                                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Cari tiket, aplikasi, OPD…"
                                        className="h-9 w-full rounded-xl border border-line bg-canvas pl-9 pr-3 text-xs text-ink placeholder:text-slate-400 focus:border-brand-400 focus:bg-white focus:outline-none"
                                    />
                                </label>
                            )}
                        </div>
                        {filteredInquiries.length + filteredQueue.length > 0 ? (
                            <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                {filteredInquiries.map((inq) => (
                                    <li key={`inq-${inq.id}`} className="flex flex-col gap-2.5 px-4 py-3.5 sm:flex-row sm:items-center sm:px-5">
                                        <span className="self-start rounded-md bg-[#FDECEC] px-2 py-0.5 text-xs font-semibold text-[#8A1F1F] sm:self-center">
                                            {inq.kind === 'teguran' ? 'Teguran pimpinan' : 'Pertanyaan pimpinan'}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-semibold text-ink">{inq.request.ticket_no} — {inq.request.title}</span>
                                            <span className="block truncate text-xs text-muted">{inq.from}: "{inq.message}"</span>
                                        </span>
                                        <Link
                                            href={`/permohonan/${inq.request.id}`}
                                            className="inline-flex min-h-[40px] w-full shrink-0 items-center justify-center rounded-xl bg-brand-900 px-3.5 text-xs font-semibold text-white hover:bg-brand-800 sm:min-h-[34px] sm:w-auto"
                                        >
                                            Jawab
                                        </Link>
                                    </li>
                                ))}
                                {filteredQueue.map((s) => {
                                    const tag = s.fill ? 'Isi data pemohon' : s.status === 'review' ? 'Tinjauan ulang' : s.status === 'ready' ? 'Siap dikerjakan' : s.mine ? 'Sedang Anda kerjakan' : 'Sedang dikerjakan tim';
                                    const tone = s.status === 'review' ? 'bg-[#FDECEC] text-[#8A1F1F]' : s.status === 'ready' ? 'bg-[#E2F4EE] text-[#0B5B46]' : 'bg-[#FCF1DC] text-[#7A4A06]';
                                    return (
                                        <li key={s.id} className="flex flex-col gap-2.5 px-4 py-3.5 sm:flex-row sm:items-center sm:px-5">
                                            {s.emergency && <span className="self-start rounded-md bg-rose-600 px-2 py-0.5 text-xs font-semibold text-white sm:self-center">Darurat</span>}
                                            <span className={cn('self-start rounded-md px-2 py-0.5 text-xs font-semibold sm:self-center', tone)}>{tag}</span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold text-ink">{s.name} — {s.request.title}</span>
                                                <span className="block truncate text-xs text-muted">
                                                    {s.request.ticket_no} · {s.request.opd}{multiTeam ? ` · ${s.team}` : ''}{s.assignee && !s.mine ? ` · ${s.assignee}` : ''} · {timeAgo(s.since)}
                                                </span>
                                            </span>
                                            <Link
                                                href={`/permohonan/${s.request.id}`}
                                                className="inline-flex min-h-[40px] w-full shrink-0 items-center justify-center rounded-xl bg-brand-900 px-3.5 text-xs font-semibold text-white hover:bg-brand-800 sm:min-h-[34px] sm:w-auto"
                                            >
                                                {s.fill ? 'Isi data' : s.status === 'review' ? 'Jawab tinjauan' : s.status === 'ready' ? 'Mulai kerjakan' : 'Lanjutkan'}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <p className="border-t border-slate-100 px-5 py-6 text-sm text-muted">Tidak ada antrean yang cocok.</p>
                        )}
                    </Card>
                )}

                {/* Strip ringkas kontribusi bulan ini (menghemat ruang tanpa kartu besar) */}
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border border-line bg-white px-4 py-3 text-xs text-muted">
                    <span className="inline-flex items-center gap-1.5 font-semibold text-ink">
                        <CheckCircle2 className="size-4 text-[#0B5B46]" /> Bulan ini:
                    </span>
                    <span>
                        <b className="font-bold tabular-nums text-ink">{data.contribution.done_month}</b> langkah selesai
                    </span>
                    {avgLabel && (
                        <span>
                            · rata-rata <b className="font-bold tabular-nums text-ink">{avgLabel}</b>
                        </span>
                    )}
                </div>
            </div>

            {/* Kolom kanan 340px (di HP turun ke bawah sebagai lipatan ringkas): Segera giliran Anda & Menunggu pihak lain */}
            <aside className="space-y-3.5 xl:space-y-5">
                {data.upcoming.length > 0 ? (
                    <Card className="rounded-2xl border border-line shadow-none ring-0">
                        <CardHeader
                            title={<span className="flex items-center gap-2"><CalendarClock className="size-4 text-brand-700" /> Segera giliran Anda ({data.upcoming.length})</span>}
                            description="Langkah mendatang beserta perkiraan giliran."
                        />
                        <ul className="divide-y divide-slate-100 border-t border-slate-100">
                            {data.upcoming.map((s) => (
                                <li key={s.id}>
                                    <Link href={`/permohonan/${s.request.id}`} className="block px-5 py-3 hover:bg-slate-50">
                                        <p className="truncate text-sm font-semibold text-ink">{s.name} — {s.request.title}</p>
                                        <p className="mt-0.5 text-xs text-muted">
                                            {s.request.ticket_no} · {s.request.opd}
                                            {s.estimate && <span className="ml-1.5 font-semibold text-brand-700">· {s.estimate.label}</span>}
                                        </p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                ) : (
                    <div className="flex items-center justify-between rounded-2xl border border-line bg-white px-4 py-3 text-xs text-muted">
                        <span className="inline-flex items-center gap-2 font-semibold text-ink">
                            <CalendarClock className="size-4 text-brand-700" /> Segera giliran Anda
                        </span>
                        <span>Tidak ada (0)</span>
                    </div>
                )}

                {data.waitingOpd.length > 0 ? (
                    <details className="rounded-2xl border border-line bg-white" open>
                        <summary className="flex cursor-pointer list-none items-center justify-between px-4 py-3.5 text-sm font-bold text-ink sm:px-5">
                            <span className="flex items-center gap-2"><Hourglass className="size-4 text-amber-600" /> Menunggu pihak lain</span>
                            <span className="rounded-full bg-[#FCF1DC] px-2 py-0.5 text-xs font-bold text-[#7A4A06]">{data.waitingOpd.length}</span>
                        </summary>
                        <ul className="divide-y divide-slate-100 border-t border-slate-100">
                            {data.waitingOpd.map((s) => <StageItem key={s.id} s={s} compact />)}
                        </ul>
                    </details>
                ) : (
                    <div className="flex items-center justify-between rounded-2xl border border-line bg-white px-4 py-3 text-xs text-muted">
                        <span className="inline-flex items-center gap-2 font-semibold text-ink">
                            <Hourglass className="size-4 text-amber-600" /> Menunggu pihak lain
                        </span>
                        <span>Tidak ada (0)</span>
                    </div>
                )}

                <Slot name="dashboard.member.aside" />
            </aside>
        </section>
    );
}
