import { Background, Handle, Position, ReactFlow, ReactFlowProvider, type Edge, type Node, type NodeProps } from '@xyflow/react';
import { CheckCircle2, CircleDashed, FileCheck2, Flag, Play } from 'lucide-react';
import { useMemo } from 'react';
import type { StageNodeData } from '@/lib/flow';
import { buildGraph } from '@/lib/flow-graph';
import { cn, stageStatus, tc } from '@/lib/utils';
import type { Definition, Layout } from '@/types';

/** Node fase: wadah besar berisi tahap. */
export function PhaseNode({ data }: NodeProps<Node<StageNodeData>>) {
    return (
        <div className="h-full w-full rounded-2xl border border-dashed border-slate-300 bg-white/60">
            <div className="flex items-center gap-2 px-4 pt-3">
                <span className="rounded-md bg-brand-900 px-1.5 py-0.5 text-[11px] font-semibold text-white">{data.sub}</span>
                <span className="text-sm font-semibold text-slate-800">{data.label}</span>
            </div>
        </div>
    );
}

/** Node tahap: Verifikasi, Konsolidasi, tahap tim, atau titik masuk fase. */
export function StageNode({ data, selected }: NodeProps<Node<StageNodeData>>) {
    const st = data.status ? stageStatus[data.status] : null;
    if (data.kind === 'entry') {
        return (
            <div className="flex w-36 items-center gap-2 rounded-full bg-brand-900 px-3 py-2 text-xs font-semibold text-white shadow-soft">
                <Play className="size-3.5 shrink-0 fill-gold-400 text-gold-400" />
                <span className="truncate">{data.label}</span>
                <Handle type="source" position={Position.Right} className="!bg-gold-400" />
            </div>
        );
    }
    const isVer = data.kind === 'ver' || data.kind === 'kons';
    const col = tc(isVer ? 'violet' : data.color);
    const Icon = data.kind === 'ver' ? FileCheck2 : data.kind === 'kons' ? Flag : null;
    return (
        <div
            className={cn(
                'relative w-48 rounded-xl bg-white px-3 py-2.5 shadow-soft ring-1 transition-shadow',
                data.optional ? 'border border-dashed border-slate-400 ring-transparent' : 'ring-slate-200',
                data.issue && 'ring-2 ring-rose-400',
                selected && 'shadow-lift',
                data.status === 'skipped' && 'opacity-50',
            )}
        >
            {st && <span className="absolute inset-y-2 left-0 w-[3px] rounded-r" style={{ background: st.color }} />}
            <Handle type="target" position={Position.Left} />
            <div className="flex items-start gap-2">
                <span className={cn('mt-1 size-2.5 shrink-0 rounded-full', col.dot, Icon && 'hidden')} />
                {Icon && <Icon className="mt-0.5 size-4 shrink-0 text-violet-600" />}
                <div className="min-w-0">
                    <p className="truncate text-[13px] font-semibold leading-snug text-slate-900">{data.label}</p>
                    <p className="truncate text-[11px] text-slate-500">{data.sub}</p>
                </div>
            </div>
            {(st || data.optional || data.gap) && (
                <div className="mt-1.5 flex flex-wrap gap-1">
                    {st && (
                        <span className="inline-flex items-center gap-1 rounded-full px-1.5 py-px text-[10px] font-semibold" style={{ background: `${st.color}22`, color: data.status === 'waiting' ? '#64748b' : st.color }}>
                            {data.status === 'done' ? <CheckCircle2 className="size-3" /> : <CircleDashed className="size-3" />}
                            {st.label}
                        </span>
                    )}
                    {data.optional && <span className="rounded-full bg-slate-100 px-1.5 py-px text-[10px] font-medium text-slate-600">Opsional</span>}
                    {data.gap && <span className="rounded-full bg-gold-50 px-1.5 py-px text-[10px] font-medium text-gold-600">Masa jeda</span>}
                </div>
            )}
            <Handle type="source" position={Position.Right} />
        </div>
    );
}

export const nodeTypes = { stage: StageNode, phase: PhaseNode };

/** Peta progres hanya-baca untuk halaman permohonan (dan pratinjau). */
export function FlowMap({ definition, layout, statuses, teams, height = 420, onNodeClick }: {
    definition: Definition; layout?: Layout | null; statuses?: Record<string, string>; teams?: Record<string, { name: string; color: string }>; height?: number;
    /** Uji jalan: klik titik untuk melihat tampilannya (kotak fase diabaikan). */
    onNodeClick?: (id: string) => void;
}) {
    const { nodes, edges } = useMemo(() => {
        const g = buildGraph(definition, { layout, statuses, teams });
        // Garis yang sudah dilalui diwarnai
        const done = (k: string) => ['done', 'skipped'].includes(statuses?.[k] ?? '');
        const e: Edge[] = g.edges.map((ed) =>
            statuses && done(ed.source.replace('.entry', '.ver')) && !ed.data?.auto ? { ...ed, style: { ...ed.style, stroke: '#10b981', strokeWidth: 2 } } : ed,
        );
        return { nodes: g.nodes, edges: e };
    }, [definition, layout, statuses, teams]);
    return (
        <div style={{ height }} className="overflow-hidden rounded-xl bg-slate-50/80 ring-1 ring-slate-200">
            <ReactFlowProvider>
                <ReactFlow nodes={nodes} edges={edges} nodeTypes={nodeTypes} fitView fitViewOptions={{ padding: 0.12, maxZoom: 1.1 }} nodesDraggable={false} nodesConnectable={false}
                    elementsSelectable={false} proOptions={{ hideAttribution: true }} minZoom={0.2} panOnScroll zoomOnScroll={false}
                    onNodeClick={onNodeClick ? (_, n) => n.type !== 'phase' && onNodeClick(n.id) : undefined}>
                    <Background gap={20} size={1} color="#e2e8f0" />
                </ReactFlow>
            </ReactFlowProvider>
        </div>
    );
}
