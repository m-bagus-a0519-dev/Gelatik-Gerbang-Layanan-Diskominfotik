import {
    Background, BaseEdge, Controls, EdgeLabelRenderer, getBezierPath, MarkerType, ReactFlow, ReactFlowProvider,
    useNodesState, useReactFlow, type Connection, type Edge, type EdgeProps, type Node,
} from '@xyflow/react';
import { Sparkles, Trash2, Undo2 } from 'lucide-react';
import { memo, useEffect, useMemo, useRef, useState, type DragEvent } from 'react';
import { Button } from '@/components/ui/button';
import { getElk } from '@/lib/elk';
import type { TeamInfo } from '@/lib/flow';
import { BoxNode, type BoxData } from './BoxNode';
import { boxTitle, patchBox, type Analysis, type Flow, type FlowIssue } from './types';

/** Kanvas alur: geser kotak, tarik/geser ujung garis, hapus di tengah garis atau tombol Delete, Urungkan & Rapikan. */

export const DRAG_TYPE = 'application/x-kotak-alur';

interface FlowEdgeData extends Record<string, unknown> { onDelete?: () => void }

const RemovableEdge = memo(function RemovableEdge({ id, sourceX, sourceY, targetX, targetY, sourcePosition, targetPosition, style, markerEnd, selected, data }: EdgeProps<Edge<FlowEdgeData>>) {
    const [path, lx, ly] = getBezierPath({ sourceX, sourceY, sourcePosition, targetX, targetY, targetPosition });
    return (
        <>
            <BaseEdge id={id} path={path} markerEnd={markerEnd} style={style} interactionWidth={24} />
            {selected && data?.onDelete && (
                <EdgeLabelRenderer>
                    <button
                        type="button"
                        onClick={(e) => { e.stopPropagation(); data.onDelete?.(); }}
                        style={{ transform: `translate(-50%, -50%) translate(${lx}px,${ly}px)` }}
                        className="nodrag nopan pointer-events-auto absolute flex items-center gap-1 rounded-full bg-rose-600 px-2.5 py-1 text-xs font-medium text-white shadow-md hover:bg-rose-700"
                    >
                        <Trash2 className="size-3" /> Hapus garis
                    </button>
                </EdgeLabelRenderer>
            )}
        </>
    );
});

const nodeTypes = { box: BoxNode };
const edgeTypes = { removable: RemovableEdge };

interface Props {
    flow: Flow; analysis: Analysis; issues: FlowIssue[]; teams: TeamInfo[]; verTeam?: TeamInfo; readOnly: boolean; selected: string | null;
    canUndo?: boolean; onUndo?: () => void;
    onChange: (f: Flow) => void; onSelect: (id: string | null) => void; onDropBox: (what: string, x: number, y: number) => void;
    onRequestRemove: (id: string) => void;
}

function Canvas({ flow, analysis, issues, teams, verTeam, readOnly, selected, canUndo, onUndo, onChange, onSelect, onDropBox, onRequestRemove }: Props) {
    const { screenToFlowPosition, fitView } = useReactFlow();
    // Panel samping mengubah lebar kanvas; seluruh alur ditampilkan ulang supaya tidak ada kotak yang terpotong.
    const frame = useRef<HTMLDivElement>(null);
    useEffect(() => {
        let t = 0;
        const seen = new ResizeObserver(() => { clearTimeout(t); t = window.setTimeout(() => fitView({ padding: 0.15, maxZoom: 1 }), 120); });
        if (frame.current) seen.observe(frame.current);
        return () => { clearTimeout(t); seen.disconnect(); };
    }, [fitView]);
    // Kotak baru bisa jatuh di luar layar; tampilkan lagi seluruh alur setelah kotaknya terukur.
    useEffect(() => { const t = setTimeout(() => fitView({ padding: 0.15, maxZoom: 1 }), 120); return () => clearTimeout(t); }, [flow.nodes.length, fitView]);
    const [line, setLine] = useState<string | null>(null);
    const [nodes, setNodes, onNodesChange] = useNodesState<Node<BoxData>>([]);

    const removeLineById = (edgeId: string) => {
        onChange({ ...flow, edges: flow.edges.filter((e) => `${e.from}>${e.to}` !== edgeId) });
        setLine(null);
    };

    // Keyboard Delete / Backspace untuk menghapus garis atau kotak terpilih (bukan saat mengetik di input).
    useEffect(() => {
        if (readOnly) return;
        const onKey = (e: KeyboardEvent) => {
            const tag = (e.target as HTMLElement | null)?.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target as HTMLElement | null)?.isContentEditable) return;
            if (e.key === 'Delete' || e.key === 'Backspace') {
                if (line) { e.preventDefault(); removeLineById(line); }
                else if (selected) {
                    const b = flow.nodes.find((x) => x.id === selected);
                    if (b && b.kind !== 'start' && b.kind !== 'end') { e.preventDefault(); onRequestRemove(selected); }
                }
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [readOnly, line, selected, flow]);

    const wanted = useMemo<Node<BoxData>[]>(() => flow.nodes.map((b) => {
        const team = b.kind === 'verif' ? verTeam : teams.find((t) => t.code === b.team);
        const pkg = team?.packages.find((p) => p.code === b.package);
        const role = analysis.roles[b.id];
        const opdRole = analysis.opd_roles?.[b.id];
        const sub = b.kind === 'team' ? (pkg?.name ?? 'Pilih tugas…')
            : b.kind === 'verif' ? (role === 'check' ? 'Periksa berkas' : role === 'result' ? 'Susun hasil akhir' : role === 'team' ? (pkg?.name ?? 'Tugas tim (pilih…)') : 'Sambungkan dulu')
            : b.kind === 'end' ? 'Hasil akhir'
            : b.kind === 'opd' && b.auto ? 'Hasil dikirim, langsung lanjut'
            : b.kind === 'opd' ? `${opdRole === 'gate' ? 'Buka fase baru' : 'Minta data'} · ${b.form?.components.length ?? 0} isian`
            : `${b.form?.components.length ?? 0} isian`;
        const hasBlockingIssue = issues.some((i) => i.node === b.id && i.level !== 'warning');
        return {
            id: b.id, type: 'box', position: { x: b.x, y: b.y }, selected: selected === b.id, deletable: false,
            data: {
                kind: b.kind, label: b.kind === 'team' ? (b.name || team?.name || 'Tim') : boxTitle(b), sub, color: team?.color,
                broken: (b.kind !== 'start' && b.kind !== 'end' && !flow.edges.some((e) => e.to === b.id)) || hasBlockingIssue,
                onRemove: readOnly || b.kind === 'start' || b.kind === 'end' ? undefined : () => onRequestRemove(b.id),
            },
        };
    }), [flow, analysis, issues, teams, verTeam, readOnly, selected, onRequestRemove]);

    useEffect(() => { setNodes((old) => wanted.map((n) => ({ ...old.find((o) => o.id === n.id), ...n }))); }, [wanted, setNodes]);

    const edges = useMemo<Edge[]>(() => {
        const drawn: Edge<FlowEdgeData>[] = flow.edges.map((e) => {
            const id = `${e.from}>${e.to}`;
            const isSel = line === id;
            return {
                id, type: 'removable', source: e.from, target: e.to, selected: isSel,
                markerEnd: { type: MarkerType.ArrowClosed, color: isSel ? '#e11d48' : '#64748b' },
                style: isSel ? { stroke: '#e11d48', strokeWidth: 3 } : { stroke: '#64748b', strokeWidth: 2 },
                data: { onDelete: readOnly ? undefined : () => removeLineById(id) },
            };
        });
        // Satu-satunya garis otomatis: ujung segmen terakhir ke "OPD menerima hasil" (tidak melompat dari fase sebelumnya).
        const last = analysis.segments[analysis.segments.length - 1];
        const end = flow.nodes.find((b) => b.kind === 'end');
        const lastIds = new Set(last ? [...last.teams, ...(last.opds ?? []), ...Object.entries(analysis.roles).filter(([, r]) => r === 'result').map(([k]) => k)] : []);
        const auto = !last || !end || last.close !== end.id ? [] : flow.nodes
            .filter((b) => lastIds.has(b.id) && flow.edges.some((e) => e.to === b.id) && !flow.edges.some((e) => e.from === b.id))
            .map((b) => ({ id: `auto>${b.id}`, source: b.id, target: end.id, selectable: false, style: { strokeDasharray: '5 4', stroke: '#94a3b8' } }));
        return [...drawn, ...auto];
    }, [flow, analysis, line, readOnly]);

    const drop = (e: DragEvent) => {
        const what = e.dataTransfer.getData(DRAG_TYPE);
        if (!what || readOnly) return;
        e.preventDefault();
        const p = screenToFlowPosition({ x: e.clientX, y: e.clientY });
        onDropBox(what, Math.round(p.x - 96), Math.round(p.y - 28));
    };

    const handleReconnect = (oldEdge: Edge, next: Connection) => {
        if (readOnly || !next.source || !next.target || next.source === next.target) return;
        const filtered = flow.edges.filter((e) => `${e.from}>${e.to}` !== oldEdge.id);
        if (filtered.some((e) => e.from === next.source && e.to === next.target)) return;
        onChange({ ...flow, edges: [...filtered, { from: next.source, to: next.target }] });
        setLine(null);
    };

    const tidy = async () => {
        const elk = await getElk();
        const res = await elk.layout({
            id: 'root',
            layoutOptions: { 'elk.algorithm': 'layered', 'elk.direction': 'RIGHT', 'elk.spacing.nodeNode': '36', 'elk.layered.spacing.nodeNodeBetweenLayers': '64' },
            children: flow.nodes.map((b) => ({ id: b.id, width: 192, height: 64 })),
            edges: flow.edges.map((e) => ({ id: `${e.from}>${e.to}`, sources: [e.from], targets: [e.to] })),
        });
        const pos = Object.fromEntries((res.children ?? []).map((c) => [c.id, { x: Math.round(c.x ?? 0), y: Math.round(c.y ?? 0) }]));
        onChange({ ...flow, nodes: flow.nodes.map((b) => (pos[b.id] ? { ...b, ...pos[b.id] } : b)) });
        setTimeout(() => fitView({ padding: 0.2, maxZoom: 1 }), 50);
    };

    return (
        <div className="space-y-2">
            <div ref={frame} className="relative h-[540px] overflow-hidden rounded-2xl bg-slate-50 ring-1 ring-slate-200" onDrop={drop} onDragOver={(e) => e.preventDefault()}>
                <ReactFlow
                    nodes={nodes} edges={edges} nodeTypes={nodeTypes} edgeTypes={edgeTypes}
                    onNodesChange={onNodesChange} minZoom={0.2} fitView fitViewOptions={{ maxZoom: 1, padding: 0.2 }}
                    nodesDraggable={!readOnly} nodesConnectable={!readOnly} edgesReconnectable={!readOnly} deleteKeyCode={null}
                    onReconnect={handleReconnect}
                    onNodeClick={(_, n) => { setLine(null); onSelect(n.id); }}
                    onNodeDragStop={(_, n) => onChange(patchBox(flow, n.id, { x: Math.round(n.position.x), y: Math.round(n.position.y) }))}
                    onEdgeClick={(_, e) => !readOnly && !e.id.startsWith('auto>') && (onSelect(null), setLine(e.id))}
                    onPaneClick={() => { setLine(null); onSelect(null); }}
                    onConnect={(c) => {
                        if (!c.source || !c.target || c.source === c.target || flow.edges.some((e) => e.from === c.source && e.to === c.target)) return;
                        onChange({ ...flow, edges: [...flow.edges, { from: c.source, to: c.target }] });
                    }}
                >
                    <Background />
                    <Controls showInteractive={false} />
                </ReactFlow>
                {!readOnly && (
                    <div className="absolute top-3 right-3 flex items-center gap-1.5">
                        {onUndo && <Button variant="secondary" size="sm" onClick={onUndo} disabled={!canUndo} title="Urungkan (Ctrl+Z)"><Undo2 className="size-3.5" /> Urungkan</Button>}
                        <Button variant="secondary" size="sm" onClick={tidy} title="Tata ulang posisi kotak otomatis"><Sparkles className="size-3.5" /> Rapikan</Button>
                    </div>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                <span><span className="mr-1 inline-block size-2.5 rounded-full bg-brand-900 align-middle" /> Kotak OPD: bisa ditaruh di tengah alur</span>
                <span><span className="mr-1 inline-block size-2.5 rounded-sm ring-2 ring-rose-500 align-middle" /> Merah: belum tersambung / perlu diperbaiki</span>
                <span>Klik garis untuk Hapus atau geser ujungnya · tombol Delete juga aktif.</span>
            </div>
            <p className="text-xs text-slate-500">Revisi, pengembalian ke OPD, dan tinjau ulang tersedia otomatis di setiap langkah, tidak perlu digambar.</p>
        </div>
    );
}

export function FlowCanvas(props: Props) {
    return <ReactFlowProvider><Canvas {...props} /></ReactFlowProvider>;
}
