import { AlertTriangle, Check, ChevronRight, Clock, Minus, Play, Sparkles } from 'lucide-react';
import { ACTIVE_STATUSES, type TrackModel, type TrackNode } from '@/lib/track';
import { cn, stageStatus, tc } from '@/lib/utils';

/**
 * Tampilan perjalanan permohonan versi HP (≤768px):
 * linimasa vertikal dari atas ke bawah, langkah paralel dikelompokkan dalam blok "Berjalan bersamaan",
 * setiap kartu punya ikon status + badge teks jelas dan bisa diketuk untuk membuka rinciannya.
 */

interface Props {
    model: TrackModel;
    selectedKey?: string;
    onSelect: (key: string) => void;
}

const dotStyle: Record<string, string> = {
    done: 'bg-[#0B5B46] text-white ring-emerald-100',
    in_progress: 'bg-brand-900 text-gold-400 ring-brand-100',
    ready: 'bg-brand-600 text-white ring-brand-100',
    waiting_opd: 'bg-[#FCF1DC] text-[#7A4A06] ring-amber-200',
    review: 'bg-[#FDECEC] text-[#8A1F1F] ring-rose-200',
    skipped: 'bg-slate-200 text-slate-500 ring-slate-100',
    stopped: 'bg-rose-100 text-rose-700 ring-rose-200',
    waiting: 'bg-white text-slate-400 ring-slate-200',
};

const pillStyle: Record<string, string> = {
    done: 'bg-[#E2F4EE] text-[#0B5B46]',
    in_progress: 'bg-[#E7EEFB] text-[#1F3E85]',
    ready: 'bg-brand-50 text-brand-700',
    waiting_opd: 'bg-[#FCF1DC] text-[#7A4A06]',
    review: 'bg-[#FDECEC] text-[#8A1F1F]',
    skipped: 'bg-slate-100 text-slate-500',
    stopped: 'bg-[#FDECEC] text-[#8A1F1F]',
    waiting: 'bg-slate-100 text-slate-500',
};

function StatusDot({ status }: { status: string }) {
    const cls = dotStyle[status] ?? dotStyle.waiting;
    return (
        <span className={cn('relative z-10 flex size-7 shrink-0 items-center justify-center rounded-full ring-4', cls)}>
            {status === 'done' && <Check className="size-3.5 stroke-[2.75]" />}
            {status === 'in_progress' && <Play className="size-3 fill-current" />}
            {status === 'ready' && <Sparkles className="size-3.5" />}
            {status === 'waiting_opd' && <Clock className="size-3.5" />}
            {status === 'review' && <AlertTriangle className="size-3.5" />}
            {(status === 'skipped' || status === 'stopped') && <Minus className="size-3.5" />}
            {status === 'waiting' && <span className="size-2 rounded-full bg-slate-300" />}
        </span>
    );
}

export function MobileTrack({ model, selectedKey, onSelect }: Props) {
    // Hitung ringkasan langkah yang relevan (bukan titik start).
    const stepNodes = model.nodes.filter((n) => n.kind !== 'start');
    const doneCount = stepNodes.filter((n) => n.status === 'done' || n.status === 'skipped').length;
    const pct = stepNodes.length ? Math.round((doneCount / stepNodes.length) * 100) : 0;

    return (
        <div className="px-4 py-4 md:hidden">
            {/* Ringkasan kemajuan singkat */}
            <div className="mb-4 rounded-xl bg-canvas px-3.5 py-2.5">
                <div className="flex items-center justify-between text-xs">
                    <span className="font-semibold text-ink">Kemajuan alur</span>
                    <span className="font-bold tabular-nums text-brand-700">{doneCount} dari {stepNodes.length} langkah ({pct}%)</span>
                </div>
                <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-200/80">
                    <div className="h-full rounded-full bg-[#0B5B46] transition-all" style={{ width: `${pct === 0 ? 0 : Math.max(pct, 4)}%` }} />
                </div>
            </div>

            <div className="space-y-5">
                {model.phases.map((ph, phaseIdx) => {
                    const phaseNodes = model.nodes.filter((n) => n.phase === ph.key);
                    // Kelompokkan per kolom (urutan vertikal); kolom dengan >1 node = berjalan bersamaan (paralel).
                    const colMap = new Map<number, TrackNode[]>();
                    phaseNodes.forEach((n) => colMap.set(n.col, [...(colMap.get(n.col) ?? []), n]));
                    const cols = Array.from(colMap.entries()).sort(([a], [b]) => a - b);

                    return (
                        <div key={ph.key}>
                            {model.phases.length > 1 && (
                                <div className="mb-3 flex items-center gap-2">
                                    <span className="rounded-md bg-brand-900 px-2 py-0.5 text-[10px] font-bold text-gold-400">
                                        Bagian {phaseIdx + 1}
                                    </span>
                                    <span className="truncate text-xs font-bold text-ink">{ph.name}</span>
                                </div>
                            )}

                            <div className="relative space-y-2.5 pl-1">
                                {/* Garis vertikal penghubung di belakang titik status */}
                                <div className="pointer-events-none absolute bottom-5 left-[17px] top-5 w-0.5 bg-slate-200" aria-hidden="true" />

                                {cols.map(([col, group]) => {
                                    const isParallel = group.length > 1;
                                    if (isParallel) {
                                        const allDone = group.every((n) => n.status === 'done' || n.status === 'skipped');
                                        const anyActive = group.some((n) => ACTIVE_STATUSES.includes(n.status));
                                        const groupStatus = allDone ? 'done' : anyActive ? 'in_progress' : 'waiting';
                                        return (
                                            <div key={col} className="relative flex items-start gap-3">
                                                <div className="pt-2">
                                                    <StatusDot status={groupStatus} />
                                                </div>
                                                <div className="min-w-0 flex-1 rounded-2xl border border-line bg-canvas/80 p-2.5">
                                                    <p className="mb-2 px-1 text-[11px] font-bold text-brand-700">
                                                        Berjalan bersamaan · {group.length} langkah
                                                    </p>
                                                    <div className="space-y-1.5">
                                                        {group.map((node) => (
                                                            <StepCard
                                                                key={node.key}
                                                                node={node}
                                                                selected={selectedKey === node.key}
                                                                onSelect={() => onSelect(node.key)}
                                                                compact
                                                            />
                                                        ))}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    }

                                    const node = group[0];
                                    return (
                                        <div key={node.key} className="relative flex items-start gap-3">
                                            <div className="pt-2.5">
                                                <StatusDot status={node.status} />
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <StepCard
                                                    node={node}
                                                    selected={selectedKey === node.key}
                                                    onSelect={() => onSelect(node.key)}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

function StepCard({ node, selected, onSelect, compact = false }: { node: TrackNode; selected: boolean; onSelect: () => void; compact?: boolean }) {
    const isActive = ACTIVE_STATUSES.includes(node.status);
    const st = stageStatus[node.status];
    const badgeCls = pillStyle[node.status] ?? pillStyle.waiting;

    return (
        <button
            type="button"
            data-track-node
            aria-pressed={selected}
            onClick={onSelect}
            className={cn(
                'flex w-full items-center gap-2.5 rounded-xl border text-left transition',
                compact ? 'px-3 py-2.5' : 'px-3.5 py-3',
                selected
                    ? 'border-brand-900 bg-brand-50/70 ring-1 ring-brand-900/20'
                    : isActive
                        ? 'border-brand-300 bg-white'
                        : 'border-line bg-white hover:border-slate-300',
            )}
        >
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className={cn('text-xs font-bold leading-snug', node.status === 'skipped' ? 'text-slate-400 line-through' : 'text-ink')}>
                        {node.label}
                    </span>
                    {node.optional && <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-muted">opsional</span>}
                </div>
                <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                    {node.team && (
                        <span className="inline-flex items-center gap-1 text-[11px] text-muted">
                            <span className={cn('size-1.5 rounded-full', tc(node.teamColor).dot)} />
                            <span className="truncate">{node.team}</span>
                        </span>
                    )}
                    {st && (
                        <span className={cn('rounded-full px-2 py-0.5 text-[10px] font-bold', badgeCls)}>
                            {st.label}
                        </span>
                    )}
                </div>
            </div>
            <ChevronRight className={cn('size-4 shrink-0', selected ? 'text-brand-900' : 'text-slate-300')} />
        </button>
    );
}
