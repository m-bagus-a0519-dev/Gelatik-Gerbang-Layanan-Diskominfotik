import { Link } from '@inertiajs/react';
import { ChevronRight, Siren, Timer } from 'lucide-react';
import { Icon } from '@/components/icons';
import { RequestStatusBadge } from '@/components/ui/misc';
import { cn, timeAgo } from '@/lib/utils';
import type { RequestSummary } from '@/types';

/** Warna garis urgensi di sisi kiri (docs/17 §4): merah darurat/tertahan, kuning menunggu OPD, hijau selesai, biru berjalan. */
export function urgencyBorder(r: RequestSummary): string {
    if (r.is_emergency || r.is_stalled) return 'border-l-[#C83737]';
    if (r.status === 'selesai') return 'border-l-[#0B5B46]';
    if (r.status === 'perbaikan' || r.status === 'jeda' || r.active_stages.some((s) => s.status === 'waiting_opd')) return 'border-l-gold-400';
    return 'border-l-brand-600';
}

/** Jalur bagian ringkas: segmen per bagian alur, yang sedang berjalan diisi sesuai kemajuan. */
export function PhaseTrack({ r, className }: { r: RequestSummary; className?: string }) {
    const n = Math.max(1, r.phase_count);
    const cur = r.phase_position ?? 1;
    const closed = ['selesai'].includes(r.status);
    return (
        <div className={cn('flex gap-1', className)} aria-label={`Bagian ${cur} dari ${n}, kemajuan ${r.progress}%`}>
            {Array.from({ length: n }).map((_, i) => {
                const done = closed || i + 1 < cur;
                const active = !closed && i + 1 === cur;
                return (
                    <div key={i} className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200/80">
                        <div
                            className={cn('h-full rounded-full', done ? 'w-full bg-[#0B5B46]' : active ? 'bg-brand-600' : 'w-0')}
                            style={active ? { width: `${r.progress === 0 ? 0 : Math.max(8, Math.min(100, r.progress * n - (cur - 1) * 100))}%` } : undefined}
                        />
                    </div>
                );
            })}
        </div>
    );
}

/** Baris daftar desktop (mode Daftar): chip langkah netral agar warna status & urgensi menonjol. */
export function RequestRow({ r, showOpd = true }: { r: RequestSummary; showOpd?: boolean }) {
    return (
        <Link
            href={`/permohonan/${r.id}`}
            className="group grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 px-5 py-4 transition-colors hover:bg-slate-50/80 md:grid-cols-[auto_minmax(0,1fr)_220px_160px] md:items-center"
        >
            <div className={cn('flex size-10 items-center justify-center rounded-xl ring-1', r.is_emergency ? 'bg-[#FDECEC] text-[#8A1F1F] ring-rose-200' : 'bg-brand-50 text-brand-800 ring-brand-100')}>
                <Icon name={r.service.icon} className="size-5" />
            </div>
            <div className="min-w-0">
                <div className="flex items-center gap-2">
                    <p className="truncate font-semibold text-ink group-hover:text-brand-900">{r.title}</p>
                    {r.is_emergency && <span className="inline-flex shrink-0 items-center gap-0.5 rounded bg-[#FDECEC] px-1.5 py-0.5 text-[10px] font-bold text-[#8A1F1F]"><Siren className="size-3" /> Darurat</span>}
                    {r.is_stalled && !r.is_emergency && <span className="inline-flex shrink-0 items-center gap-0.5 rounded bg-[#FDECEC] px-1.5 py-0.5 text-[10px] font-bold text-[#8A1F1F]"><Timer className="size-3" /> Tertahan</span>}
                </div>
                <p className="mt-0.5 truncate text-sm text-muted">
                    <span className="font-medium tabular-nums text-ink">{r.ticket_no ?? 'Draf'}</span>
                    <span className="mx-1.5 text-slate-300">/</span>
                    {r.service.name}
                    {showOpd && (
                        <>
                            <span className="mx-1.5 text-slate-300">/</span>
                            {r.opd.short ?? r.opd.name}
                        </>
                    )}
                </p>
            </div>
            <div className="col-start-2 min-w-0 md:col-start-auto">
                <div className="mb-1.5 flex items-center justify-between text-xs text-muted">
                    <span className="truncate">{r.phase ?? '—'}</span>
                    <span className="tabular-nums">{r.progress}%</span>
                </div>
                <PhaseTrack r={r} />
                {r.active_stages.length > 0 && (
                    <div className="mt-1.5 flex flex-wrap gap-1">
                        {r.active_stages.slice(0, 2).map((s, i) => (
                            <span key={i} className="inline-flex max-w-full items-center truncate rounded-md bg-slate-100 px-1.5 py-px text-[11px] font-medium text-slate-700">
                                {s.name}
                            </span>
                        ))}
                        {r.active_stages.length > 2 && (
                            <span className="rounded-md bg-slate-100 px-1.5 py-px text-[11px] font-medium text-muted">
                                +{r.active_stages.length - 2}
                            </span>
                        )}
                    </div>
                )}
            </div>
            <div className="col-start-2 flex items-center justify-between gap-2 md:col-start-auto md:flex-col md:items-end md:justify-center">
                <RequestStatusBadge status={r.display_status ?? r.status} />
                <span className="text-xs text-slate-400">{timeAgo(r.updated_at)}</span>
            </div>
        </Link>
    );
}

/**
 * Item Compact Inbox untuk Split-View (panel kiri desktop) & Daftar Mobile peran internal (docs/17 §4):
 * tanpa gutter ikon kiri, garis urgensi di sisi kiri, 3 baris bersih, ketuk membuka pratinjau.
 */
export function CompactRequestItem({ r, selected, showOpd = true, onSelect }: {
    r: RequestSummary;
    selected?: boolean;
    showOpd?: boolean;
    onSelect: () => void;
}) {
    const firstStage = r.active_stages[0];
    const moreStages = r.active_stages.length > 1 ? ` (+${r.active_stages.length - 1})` : '';
    const position = firstStage ? `${firstStage.name}${moreStages}` : r.status_label;

    return (
        <button
            type="button"
            onClick={onSelect}
            className={cn(
                'w-full rounded-2xl border border-l-4 bg-white px-3.5 py-3 text-left transition active:scale-[0.99]',
                urgencyBorder(r),
                selected ? 'border-brand-400 bg-brand-50/40 ring-1 ring-brand-200' : 'border-line hover:border-slate-300 hover:bg-slate-50/60',
            )}
        >
            <div className="flex items-center justify-between gap-2 text-[11px] text-muted">
                <span className="flex min-w-0 items-center gap-1.5 truncate">
                    <Icon name={r.service.icon} className="size-3.5 shrink-0 text-brand-700" />
                    <span className="font-semibold tabular-nums text-ink">{r.ticket_no ?? 'Draf'}</span>
                    {showOpd && <span className="truncate">· {r.opd.short ?? r.opd.name}</span>}
                    {r.channel === 'letter' && <span className="shrink-0">· surat</span>}
                    {r.channel === 'bot' && <span className="shrink-0">· bot</span>}
                </span>
                <span className="shrink-0">{timeAgo(r.updated_at)}</span>
            </div>
            <p className="mt-1 line-clamp-2 text-sm font-bold leading-snug text-ink">{r.title}</p>
            <div className="mt-2 flex items-center justify-between gap-2 text-xs">
                <span className="truncate text-muted">
                    {r.is_emergency && <b className="mr-1.5 text-[#8A1F1F]">Darurat ·</b>}
                    {r.is_stalled && !r.is_emergency && <b className="mr-1.5 text-[#8A1F1F]">Tertahan ·</b>}
                    {position}
                </span>
                <span className="flex shrink-0 items-center gap-1 text-[11px] font-semibold tabular-nums text-brand-700">
                    {r.progress}% <ChevronRight className="size-3.5 text-slate-400" />
                </span>
            </div>
        </button>
    );
}

/** Kartu lega 3 baris khusus OPD (mobile & desktop grid 2 kolom). */
export function OpdRequestCard({ r }: { r: RequestSummary }) {
    const firstStage = r.active_stages[0];
    const more = r.active_stages.length > 1 ? ` (+${r.active_stages.length - 1})` : '';
    const needFill = r.status === 'perbaikan' || r.status === 'jeda' || r.active_stages.some((s) => s.status === 'waiting_opd');
    const where = needFill ? 'Menunggu data dari Anda' : firstStage ? `Sedang di: ${firstStage.name}${more}` : r.status_label;

    return (
        <Link
            href={`/permohonan/${r.id}`}
            className={cn(
                'flex flex-col gap-2.5 rounded-2xl border border-l-4 bg-white p-4 transition hover:border-brand-300 hover:shadow-soft active:scale-[0.99]',
                urgencyBorder(r),
                needFill ? 'border-amber-300 bg-[#FFFBF2]' : 'border-line',
            )}
        >
            <div className="flex items-center justify-between gap-2">
                <span className="flex min-w-0 items-center gap-1.5 truncate text-xs text-muted">
                    <Icon name={r.service.icon} className="size-4 shrink-0 text-brand-700" />
                    <span className="font-semibold tabular-nums text-ink">{r.ticket_no ?? 'Draf'}</span>
                    <span className="truncate">· {r.service.name}</span>
                </span>
                <RequestStatusBadge status={r.display_status ?? r.status} />
            </div>
            <div>
                <p className="line-clamp-2 text-[15px] font-bold leading-snug text-ink">{r.title}</p>
                {r.applicant && <p className="mt-0.5 text-xs text-muted">Diajukan oleh {r.applicant}</p>}
            </div>
            <PhaseTrack r={r} />
            <div className="flex items-center justify-between gap-2 text-xs">
                <span className={cn('truncate', needFill ? 'font-semibold text-[#7A4A06]' : 'text-muted')}>{where}</span>
                <span className="flex shrink-0 items-center gap-1 text-slate-400">
                    {timeAgo(r.updated_at)} <ChevronRight className="size-3.5" />
                </span>
            </div>
        </Link>
    );
}
