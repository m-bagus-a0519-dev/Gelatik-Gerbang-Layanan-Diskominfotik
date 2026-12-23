import { Check, Clock, Flag, Hourglass, Layers, Minus, RotateCcw, ShieldCheck, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { TrackNode } from '@/lib/track';
import { DOT, LABEL_W, cx, cy } from './geometry';

/** Satu titik tahap di progress bar: lingkaran berwarna sesuai status, nama, dan tim. Bisa diklik untuk detail. */

const dotStyle: Record<string, string> = {
    done: 'bg-emerald-500 text-white ring-emerald-200',
    in_progress: 'bg-brand-700 text-white ring-brand-200 shadow-[0_0_0_6px_rgba(53,87,238,0.12)]',
    ready: 'bg-violet-500 text-white ring-violet-200',
    waiting_opd: 'bg-amber-400 text-amber-950 ring-amber-200',
    review: 'bg-rose-500 text-white ring-rose-200',
    stopped: 'bg-slate-400 text-white ring-slate-200',
    skipped: 'border border-dashed border-slate-300 bg-white text-slate-400 ring-transparent',
    waiting: 'bg-white text-slate-500 ring-slate-200',
};

const kindIcon = { start: Flag, ver: ShieldCheck, kons: Layers, gap: Hourglass } as const;

const statusIcon = (status: string) => {
    if (status === 'done') return <Check className="size-4" strokeWidth={3} />;
    if (status === 'stopped') return <X className="size-4" strokeWidth={3} />;
    if (status === 'review') return <RotateCcw className="size-4" strokeWidth={2.5} />;
    if (status === 'waiting_opd') return <Clock className="size-4" strokeWidth={2.5} />;
    if (status === 'skipped') return <Minus className="size-4" />;
    return null;
};

export function TrackNodeDot({ node, index, selected, onSelect }: { node: TrackNode; index: number; selected: boolean; onSelect: () => void }) {
    const Kind = node.kind !== 'team' ? kindIcon[node.kind] : null;
    const icon = Kind ? <Kind className="size-4" strokeWidth={2.5} /> : statusIcon(node.status) ?? <span className="text-xs font-bold tabular-nums">{index}</span>;
    const cls = node.kind === 'start' ? 'bg-brand-900 text-gold-300 ring-brand-200' : dotStyle[node.status] ?? dotStyle.waiting;
    const x = cx(node.col);
    const y = cy(node.row);
    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            title={node.label}
            className={cn('group absolute flex flex-col items-center rounded-xl text-center outline-none focus-visible:ring-2 focus-visible:ring-gold-400')}
            style={{ left: x - LABEL_W / 2, top: y - DOT / 2, width: LABEL_W }}
        >
            <span className={cn(
                'flex items-center justify-center rounded-full ring-4 transition-transform duration-150 group-hover:scale-110',
                cls,
                selected && 'ring-gold-400 ring-offset-2 ring-offset-white',
            )} style={{ width: DOT, height: DOT }}>
                {icon}
            </span>
            <span className="mt-2 block w-full px-1">
                <span className={cn('block truncate text-sm font-semibold', selected ? 'text-brand-950' : 'text-slate-800')}>{node.label}</span>
                {/* S-4: penanda opsional satu baris dengan tim, agar tidak turun mendekati titik di bawahnya pada tahap bertumpuk. */}
                {(node.team || node.optional) && (
                    <span className="block truncate text-xs text-slate-500">
                        {node.team}
                        {node.optional && <span className="font-medium text-slate-400">{node.team ? ' · ' : ''}opsional</span>}
                    </span>
                )}
            </span>
        </button>
    );
}
