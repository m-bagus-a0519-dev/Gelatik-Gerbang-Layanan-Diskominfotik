import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle, MessageSquareWarning, Timer } from 'lucide-react';
import { useState } from 'react';
import { CoordinatorBoard, type CoordinatorBoardData } from '@/components/dashboard/CoordinatorBoard';
import { MemberHome, type MemberData } from '@/components/dashboard/MemberHome';
import { SupervisorHome, type SupervisorData } from '@/components/dashboard/SupervisorHome';
import { NotificationPromptCard } from '@/components/pwa/NotificationGate';
import { RequestRow } from '@/components/RequestRow';
import { Slot } from '@/components/Slot';
import { Card, CardHeader } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout';
import { cn, firstName, tc, timeAgo } from '@/lib/utils';
import type { RequestSummary, SharedProps } from '@/types';

/**
 * Beranda peran internal (docs/16 §6–9):
 * merakit MemberHome (anggota), CoordinatorBoard (koordinator), SupervisorHome (pengawas/pimpinan),
 * dan ringkasan fungsional untuk Admin Web / Superadmin.
 */

interface Props {
    stats: { verifikasi: number; diproses: number; jeda: number; selesai: number };
    teamLoad: { name: string; code: string; color: string; active: number; waiting: number }[];
    stalled: RequestSummary[];
    recent: RequestSummary[];
    stalledDays: number;
    member?: MemberData | null;
    coordinatorBoards?: CoordinatorBoardData[];
    supervision?: SupervisorData | null;
    inquiries: { id: number; kind: string; message: string; from: string; team?: string; request: { id: number; ticket_no: string; title: string }; created_at: string }[];
}

const greet = () => {
    const h = new Date().getHours();
    return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
};

export default function InternalDashboard({ stats, teamLoad, stalled, recent, inquiries, stalledDays, member = null, coordinatorBoards = [], supervision = null }: Props) {
    const { user } = usePage<SharedProps>().props.auth!;
    const [focus, setFocus] = useState<'all' | 'work' | 'supervision'>('all');

    const isAdmin = user.role === 'admin_web' || user.role === 'superadmin';
    const hasWork = !!member || coordinatorBoards.length > 0;
    const hasBoth = hasWork && !!supervision;
    const showWork = focus !== 'supervision';
    const showSup = focus !== 'work';
    const maxLoad = Math.max(1, ...teamLoad.map((t) => t.active + t.waiting));

    return (
        <AppLayout title="Beranda" active="beranda">
            {/* UA-8: pegawai tanpa keanggotaan tim dan tanpa lingkup pengawasan diberi penjelasan. */}
            {user.role === 'pegawai' && !user.teams.length && !user.can.supervise && (
                <div className="mb-6 rounded-2xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06] ring-1 ring-amber-200">
                    Anda belum tergabung dalam tim mana pun, jadi belum ada tugas atau pantauan. Minta admin website menambahkan keanggotaan tim Anda.
                </div>
            )}

            {/* Kepala beranda anggota/admin/peran ganda (pengawas murni memakai kepala di SupervisorHome) */}
            {(isAdmin || hasWork || !supervision) && (
                <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-sm text-muted">
                            {greet()}, {firstName(user.name)}
                            {member?.teams.length ? ` · ${member.teams.join(', ')}` : ''}
                        </p>
                        <h1 className="text-2xl font-extrabold tracking-[-0.02em] text-ink sm:text-[32px]">
                            {member
                                ? member.totalTodo === 0
                                    ? 'Hari ini tidak ada antrean untuk Anda'
                                    : `Hari ini ada ${member.totalTodo} hal untuk Anda`
                                : coordinatorBoards.length > 0
                                    ? `Papan koordinasi tim`
                                    : 'Ringkasan portal layanan'}
                        </h1>
                    </div>
                    <div className="flex flex-col items-start gap-2 sm:items-end">
                        {hasBoth && (
                            <div className="inline-flex rounded-xl bg-slate-200/70 p-0.5 text-xs font-semibold">
                                {([
                                    ['all', 'Semua'],
                                    ['work', member ? `Pekerjaan saya (${member.totalTodo})` : 'Tim saya'],
                                    ['supervision', supervision && supervision.kpis.stalled > 0 ? `Pengawasan (${supervision.kpis.stalled} tertahan)` : 'Pengawasan'],
                                ] as const).map(([v, lbl]) => (
                                    <button
                                        key={v}
                                        type="button"
                                        onClick={() => setFocus(v)}
                                        className={cn('rounded-lg px-3 py-1.5 transition', focus === v ? 'bg-white text-ink' : 'text-muted hover:text-ink')}
                                    >
                                        {lbl}
                                    </button>
                                ))}
                            </div>
                        )}
                        {isAdmin && (
                            <p className="flex flex-wrap gap-x-3 text-xs text-muted sm:text-sm">
                                {[
                                    ['di Tim Verifikasi', stats.verifikasi, '/permohonan?tab=semua&status=verifikasi'],
                                    ['dikerjakan tim', stats.diproses, '/permohonan?tab=semua&status=diproses'],
                                    ['menunggu OPD', stats.jeda, '/permohonan?tab=semua&status=menunggu_opd'],
                                    ['selesai', stats.selesai, '/permohonan?tab=selesai'],
                                ].map(([label, value, href]) => (
                                    <Link key={label as string} href={href as string} className="hover:text-brand-700 hover:underline">
                                        <b className="font-bold tabular-nums text-ink">{value}</b> {label}
                                    </Link>
                                ))}
                            </p>
                        )}
                    </div>
                </div>
            )}

            {/* Kartu izin notifikasi setiap kunjungan sampai diizinkan (docs/14 §3) */}
            <NotificationPromptCard />

            {/* 1. Beranda anggota tim */}
            {showWork && member && <MemberHome data={member} />}

            {/* 2. Papan koordinator (tetap tampil di atas Pengawasan bila koordinator + pengawas) */}
            {showWork && coordinatorBoards.map((b) => <CoordinatorBoard key={b.id} board={b} />)}

            {/* 3. Beranda pengawas (Pimpinan atau Pegawai dengan lingkup pengawasan) */}
            {showSup && supervision && <SupervisorHome data={supervision} stalledDays={stalledDays} />}

            {/* 4. Ringkasan admin website / superadmin (tetap fungsional) */}
            {isAdmin && (
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="space-y-6">
                        <Card className="rounded-2xl border border-line shadow-none ring-0">
                            <CardHeader title="Beban tim saat ini" description="Langkah aktif dan langkah yang akan datang per tim." />
                            <div className="space-y-3 px-5 pb-5">
                                {teamLoad.map((t) => (
                                    <div key={t.code} className="grid grid-cols-[minmax(0,220px)_1fr_auto] items-center gap-4">
                                        <span className="truncate text-sm text-ink">{t.name.replace(/^Tim /, '')}</span>
                                        <div className="flex h-2.5 overflow-hidden rounded-full bg-slate-100">
                                            <div className={tc(t.color).dot} style={{ width: `${(t.active / maxLoad) * 100}%` }} />
                                            <div className="bg-slate-300" style={{ width: `${(t.waiting / maxLoad) * 100}%` }} />
                                        </div>
                                        <span className="w-20 text-right text-xs tabular-nums text-muted">{t.active} aktif · {t.waiting}</span>
                                    </div>
                                ))}
                            </div>
                        </Card>
                        <Card className="rounded-2xl border border-line shadow-none ring-0">
                            <CardHeader title="Aktivitas terbaru" description="Informasi saja." action={<Link href="/permohonan?tab=semua" className="text-sm font-semibold text-brand-700 hover:underline">Semua permohonan</Link>} />
                            <div className="divide-y divide-slate-100 border-t border-slate-100">{recent.map((r) => <RequestRow key={r.id} r={r} />)}</div>
                        </Card>
                    </div>
                    <aside className="space-y-6">
                        {inquiries.length > 0 && (
                            <Card className="rounded-2xl border border-line shadow-none ring-0">
                                <CardHeader title={<span className="flex items-center gap-2"><MessageSquareWarning className="size-4 text-amber-600" /> Pertanyaan pimpinan</span>} />
                                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                    {inquiries.map((q) => (
                                        <li key={q.id}>
                                            <Link href={`/permohonan/${q.request.id}`} className="block px-5 py-3 hover:bg-slate-50">
                                                <p className="text-sm text-ink">{q.message}</p>
                                                <p className="mt-1 text-xs text-muted">{q.from} · {q.request.ticket_no}</p>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}
                        <Card className="rounded-2xl border border-line shadow-none ring-0">
                            <CardHeader title={<span className="flex items-center gap-2"><Timer className="size-4 text-[#8A1F1F]" /> Lama tidak bergerak</span>} description={`Lewat batas tertahan (umumnya ${stalledDays} hari kerja).`} />
                            {stalled.length ? (
                                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                                    {stalled.map((r) => (
                                        <li key={r.id}>
                                            <Link href={`/permohonan/${r.id}`} className="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                                                <AlertTriangle className="size-4 shrink-0 text-[#8A1F1F]" />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-medium text-ink">{r.title}</span>
                                                    <span className="text-xs text-muted">{r.ticket_no} — {timeAgo(r.updated_at)}</span>
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="px-5 pb-5 text-sm text-muted">Semua permohonan bergerak.</p>
                            )}
                        </Card>
                    </aside>
                </div>
            )}

            <Slot name="dashboard.internal.bottom" />
        </AppLayout>
    );
}
