import { Link } from '@inertiajs/react';
import { ArrowUpRight, MessageSquareWarning, Siren, Timer, User } from 'lucide-react';
import { Icon } from '@/components/icons';
import { PhaseTrack } from '@/components/RequestRow';
import { Button, buttonClass } from '@/components/ui/button';
import { RequestStatusBadge, StageStatusBadge } from '@/components/ui/misc';
import { formatDate, timeAgo } from '@/lib/utils';
import type { RequestSummary } from '@/types';

/**
 * Panel pratinjau cepat permohonan (docs/17 §4):
 * dipakai di panel kanan Split-View desktop DAN di dalam BottomSheet mobile untuk peran internal.
 */
export function RequestPreviewPanel({ r, onInquire }: {
    r: RequestSummary;
    onInquire?: (req: RequestSummary) => void;
}) {
    return (
        <div className="space-y-4">
            <div className="flex items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-900 text-gold-400">
                    <Icon name={r.service.icon} className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="text-xs font-bold tabular-nums text-ink">{r.ticket_no ?? 'Draf'}</span>
                        <RequestStatusBadge status={r.display_status ?? r.status} />
                        {r.is_emergency && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold text-[#8A1F1F]">
                                <Siren className="size-3" /> Darurat
                            </span>
                        )}
                        {r.is_stalled && !r.is_emergency && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold text-[#8A1F1F]">
                                <Timer className="size-3" /> Tertahan
                            </span>
                        )}
                    </div>
                    <h3 className="mt-1 text-base font-extrabold leading-snug text-ink">{r.title}</h3>
                    <p className="mt-0.5 text-xs text-muted">
                        {r.service.name} · {r.opd.name}
                    </p>
                </div>
            </div>

            <div className="rounded-xl border border-line bg-canvas p-3.5">
                <div className="mb-1.5 flex items-center justify-between text-xs">
                    <span className="font-semibold text-ink">{r.phase ?? 'Progres keseluruhan'}</span>
                    <span className="font-bold tabular-nums text-brand-700">{r.progress}%</span>
                </div>
                <PhaseTrack r={r} />
                <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-muted">
                    {r.submitted_at && <span>Diajukan {formatDate(r.submitted_at)}</span>}
                    {r.updated_at && <span>· Diperbarui {timeAgo(r.updated_at)}</span>}
                </div>
            </div>

            <div>
                <p className="mb-2 text-xs font-bold text-ink">Langkah aktif saat ini ({r.active_stages.length})</p>
                {r.active_stages.length > 0 ? (
                    <ul className="divide-y divide-slate-100 rounded-xl border border-line bg-white">
                        {r.active_stages.map((s, idx) => (
                            <li key={s.id ?? idx} className="flex items-start justify-between gap-3 px-3.5 py-2.5">
                                <div className="min-w-0">
                                    <p className="text-sm font-semibold text-ink">{s.name}</p>
                                    <p className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-muted">
                                        <span>{s.team}</span>
                                        {s.assignee && (
                                            <span className="inline-flex items-center gap-1">
                                                · <User className="size-3" /> {s.assignee}
                                            </span>
                                        )}
                                    </p>
                                </div>
                                <StageStatusBadge status={s.status} />
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="rounded-xl border border-line bg-white px-3.5 py-3 text-xs text-muted">
                        {r.status === 'selesai' ? 'Seluruh langkah telah selesai.' : 'Tidak ada langkah tim yang aktif saat ini.'}
                    </p>
                )}
            </div>

            <div className="flex flex-wrap items-center gap-2 pt-1">
                <Link href={`/permohonan/${r.id}`} className={buttonClass({ variant: 'primary', className: 'min-h-[42px] flex-1' })}>
                    Buka halaman penuh <ArrowUpRight className="size-4" />
                </Link>
                {r.can_inquire && (r.inquiry_teams?.length ?? 0) > 0 && onInquire && (
                    <Button variant="secondary" className="min-h-[42px]" onClick={() => onInquire(r)}>
                        <MessageSquareWarning className="size-4" /> Tegur tim
                    </Button>
                )}
            </div>
        </div>
    );
}
