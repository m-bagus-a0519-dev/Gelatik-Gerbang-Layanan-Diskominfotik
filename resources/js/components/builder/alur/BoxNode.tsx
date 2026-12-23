import { Handle, Position, type Node, type NodeProps } from '@xyflow/react';
import { Building2, ShieldCheck, X } from 'lucide-react';
import { memo } from 'react';
import { cn } from '@/lib/utils';
import type { BoxKind } from './types';

export interface BoxData extends Record<string, unknown> {
    kind: BoxKind; label: string; sub: string; color?: string; broken: boolean; marker?: number; onRemove?: () => void;
}

/** Satu kotak di kanvas alur. Merah = belum punya garis masuk atau ada masalah; angka = kebutuhan belum ditanyakan. */
export const BoxNode = memo(function BoxNode({ data, selected }: NodeProps<Node<BoxData>>) {
    const opd = data.kind === 'start' || data.kind === 'opd' || data.kind === 'end';
    return (
        <div className={cn('relative w-48 rounded-xl px-3 py-2.5 text-left shadow-soft ring-2',
            opd ? 'bg-brand-900 text-white' : 'bg-white text-slate-900',
            data.broken ? 'ring-rose-500' : selected ? 'ring-gold-400' : opd ? 'ring-brand-900' : 'ring-slate-200')}>
            {data.kind !== 'start' && <Handle type="target" position={Position.Left} className="!size-3" />}
            {data.color && <span className="absolute inset-y-2 left-0 w-1 rounded-r" style={{ background: data.color }} />}
            <p className="flex items-center gap-1.5 text-sm font-semibold">
                {opd && <Building2 className="size-3.5 shrink-0" />}
                {data.kind === 'verif' && <ShieldCheck className="size-3.5 shrink-0 text-amber-600" />}
                <span className="truncate">{data.label}</span>
            </p>
            <p className={cn('truncate text-xs', opd ? 'text-brand-100' : 'text-slate-500')}>{data.sub}</p>
            {!!data.marker && (
                <span title="Ada data dibutuhkan tim yang belum ditanyakan" className="absolute -top-2 -left-2 flex size-5 items-center justify-center rounded-full bg-rose-600 text-xs font-bold text-white">{data.marker}</span>
            )}
            {data.onRemove && (
                <button type="button" onClick={(e) => { e.stopPropagation(); data.onRemove?.(); }} aria-label={`Hapus kotak ${data.label}`}
                    className="nodrag absolute -top-2 -right-2 flex size-5 items-center justify-center rounded-full bg-white text-slate-500 ring-1 ring-slate-300 hover:text-rose-600">
                    <X className="size-3" />
                </button>
            )}
            {data.kind !== 'end' && <Handle type="source" position={Position.Right} className="!size-3" />}
        </div>
    );
});
