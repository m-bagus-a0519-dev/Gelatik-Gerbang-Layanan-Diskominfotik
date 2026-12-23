import {
    Background, Controls, ReactFlow, ReactFlowProvider, useReactFlow,
    type Connection, type Edge, type Node, type OnNodesChange,
} from '@xyflow/react';
import { Plus, Trash2, Wand2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { nodeTypes } from '@/components/FlowNodes';
import { Button } from '@/components/ui/button';
import { autoLayout } from '@/lib/elk';
import { entryKey, verKey, type StageNodeData, type TeamInfo } from '@/lib/flow';
import { buildGraph } from '@/lib/flow-graph';
import { wouldCycle, type Issue } from '@/lib/flow-validate';
import type { Definition, Layout } from '@/types';
import type { Selection } from './ColumnEditor';

/**
 * Editor diagram (flowchart). Admin menarik garis "setelah" antar tahap; garis ke Konsolidasi dan
 * garis antarfase digambar otomatis. Posisi kotak disimpan terpisah di layout dan tidak memengaruhi alur.
 */
export function DiagramEditor(props: {
    def: Definition; layout: Layout | null; teams: Record<string, TeamInfo>; issues: Issue[]; selection: Selection;
    onSelect: (s: Selection) => void; onChange: (d: Definition) => void; onLayout: (l: Layout) => void; readOnly?: boolean;
    onAddStage?: (phaseKey: string) => void;
}) {
    return (
        <ReactFlowProvider>
            <Inner {...props} />
        </ReactFlowProvider>
    );
}

function Inner({ def, layout, teams, issues, selection, onSelect, onChange, onLayout, readOnly, onAddStage }: Parameters<typeof DiagramEditor>[0]) {
    const { fitView } = useReactFlow();
    const issueKeys = useMemo(() => new Set(issues.filter((i) => i.level !== 'warning').map((i) => i.stage).filter(Boolean) as string[]), [issues]);
    const graph = useMemo(() => buildGraph(def, { layout, teams, issues: issueKeys }), [def, layout, teams, issueKeys]);
    const [nodes, setNodes] = useState<Node<StageNodeData>[]>(graph.nodes);
    // Garis dikendalikan dari definisi, jadi pilihan garis disimpan sendiri: klik garis lalu Delete/Backspace atau "Hapus garis".
    const [edgeSel, setEdgeSel] = useState<string | null>(null);
    const edges = useMemo(() => graph.edges.map((e) => (e.id === edgeSel ? { ...e, selected: true, style: { ...e.style, stroke: '#e11d48', strokeWidth: 3 } } : e)), [graph.edges, edgeSel]);
    useEffect(() => {
        setNodes(graph.nodes.map((n) => ({ ...n, selected: selection.type === 'stage' && n.id === selection.key })));
    }, [graph, selection]);

    const phaseOf = (key: string) => def.phases.find((p) => p.stages.some((s) => s.key === key) || verKey(p.key) === key || entryKey(p.key) === key);

    const onConnect = useCallback((c: Connection) => {
        if (readOnly || !c.source || !c.target) return;
        // U-10: garis yang ditolak diberi alasan singkat, bukan hilang diam-diam.
        const reject = (why: string) => toast.warning(`Garis tidak bisa dibuat: ${why}`);
        const phase = phaseOf(c.target);
        const target = phase?.stages.find((s) => s.key === c.target);
        if (!phase || !target) return reject('garis hanya boleh berakhir di tahap tim. Pengajuan dan Verifikasi adalah titik awal, Konsolidasi tersambung otomatis.');
        if (phaseOf(c.source)?.key !== phase.key) return reject('kedua tahap harus di fase yang sama. Urutan antarfase diatur oleh cara fase dibuka.');
        const src = c.source === entryKey(phase.key) ? '@start' : c.source === verKey(phase.key) ? 'ver' : c.source;
        if (src !== '@start' && src !== 'ver' && !phase.stages.some((s) => s.key === src)) return reject('garis dari Konsolidasi tidak diperlukan; tahap berikutnya ada di fase lain.');
        if (src !== '@start' && src !== 'ver' && wouldCycle(phase, src, target.key)) return reject('garis ini membuat alur melingkar.');
        let after = [...(target.after?.length ? target.after : ['ver'])];
        if (src === '@start') after = ['@start'];
        else {
            after = after.filter((a) => a !== '@start');
            if (src !== 'ver') after = after.filter((a) => a !== 'ver'); // garis spesifik menggantikan "setelah verifikasi"
            if (!after.includes(src)) after.push(src);
        }
        onChange({ ...def, phases: def.phases.map((p) => (p.key === phase.key ? { ...p, stages: p.stages.map((s) => (s.key === target.key ? { ...s, after } : s)) } : p)) });
    }, [def, onChange, readOnly]);

    const onEdgesDelete = useCallback((eds: Edge[]) => {
        if (readOnly) return;
        let next = def;
        eds.forEach((e) => {
            const phase = phaseOf(e.target);
            if (!phase) return;
            const src = e.source === entryKey(phase.key) ? '@start' : e.source === verKey(phase.key) ? 'ver' : e.source;
            next = { ...next, phases: next.phases.map((p) => (p.key !== phase.key ? p : {
                ...p, stages: p.stages.map((s) => {
                    if (s.key !== e.target) return s;
                    const after = (s.after?.length ? s.after : ['ver']).filter((a) => a !== src);
                    return { ...s, after: after.length ? after : ['ver'] };
                }),
            })) };
        });
        onChange(next);
    }, [def, onChange, readOnly]);

    const onNodesChange: OnNodesChange<Node<StageNodeData>> = useCallback((changes) => {
        setNodes((ns) => changes.applyTo(ns));
        const moved = changes.getByType('position').filter((c) => c.dragging === false);
        if (moved.length && !readOnly) {
            setNodes((ns) => {
                const pos = { ...(layout?.nodes ?? {}) };
                ns.forEach((n) => { if (n.type === 'stage') pos[n.id] = { x: Math.round(n.position.x), y: Math.round(n.position.y) }; });
                onLayout({ nodes: pos });
                return ns;
            });
        }
    }, [layout, onLayout, readOnly]);

    const tidy = async () => {
        const fresh = buildGraph(def, { teams });
        onLayout(await autoLayout(fresh.nodes, fresh.edges));
        setTimeout(() => fitView({ padding: 0.1, duration: 300 }), 50);
    };

    const removeSelected = () => {
        const e = graph.edges.find((x) => x.id === edgeSel);
        if (e) onEdgesDelete([e]);
        setEdgeSel(null);
    };
    return (
        <div className="space-y-2">
        {/* UB-11: bilah alat di atas kanvas, tidak menutupi simpul. */}
        {!readOnly && (
            <div className="flex flex-wrap items-center gap-2">
                {onAddStage && def.phases.map((p, i) => (
                    <Button key={p.key} size="sm" variant="secondary" onClick={() => onAddStage(p.key)}><Plus /> Tahap{def.phases.length > 1 ? ` fase ${i + 1}` : ''}</Button>
                ))}
                {edgeSel && <Button size="sm" variant="danger" onClick={removeSelected}><Trash2 /> Hapus garis</Button>}
                <Button size="sm" variant="secondary" className="ml-auto" onClick={tidy}><Wand2 /> Rapikan</Button>
            </div>
        )}
        <div className="relative h-[calc(100vh-230px)] min-h-[520px] overflow-hidden rounded-2xl bg-slate-50 ring-1 ring-slate-200">
            <ReactFlow
                nodes={nodes} edges={edges} nodeTypes={nodeTypes}
                onNodesChange={onNodesChange} onConnect={onConnect} onEdgesDelete={onEdgesDelete}
                onEdgeClick={(_, e) => !readOnly && e.deletable !== false && setEdgeSel(e.id === edgeSel ? null : e.id)}
                onPaneClick={() => setEdgeSel(null)}
                onNodeClick={(_, n) => {
                    if (n.type === 'phase') onSelect({ type: 'phase', key: n.data.phase });
                    else if (n.data.kind === 'team') onSelect({ type: 'stage', key: n.id });
                    else onSelect({ type: 'phase', key: n.data.phase });
                }}
                // U-8: klik di area kosong (mis. setelah menggeser kanvas) tidak lagi mengganti panel kanan.
                nodesDraggable={!readOnly} nodesConnectable={!readOnly} deleteKeyCode={readOnly ? null : ['Backspace', 'Delete']}
                fitView fitViewOptions={{ padding: 0.1 }} minZoom={0.2} proOptions={{ hideAttribution: true }}
            >
                <Background gap={20} size={1} color="#dbe1ea" />
                <Controls showInteractive={false} position="bottom-left" />
            </ReactFlow>
            {!readOnly && (
                <>
                    <p className="pointer-events-none absolute inset-x-0 bottom-3 mx-auto hidden w-fit rounded-lg bg-white/90 px-3 py-1.5 text-xs text-slate-500 ring-1 ring-slate-200 md:block">
                        Tarik dari titik kanan kotak ke kotak lain untuk membuat garis. Klik garis lalu tekan Delete atau "Hapus garis".
                    </p>
                </>
            )}
        </div>
        </div>
    );
}
