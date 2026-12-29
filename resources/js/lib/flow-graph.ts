import type { Edge, Node } from '@xyflow/react';
import type { Definition, Layout, StageDef } from '@/types';
import { afterOf, entryKey, konsKey, levels, needsVerification, verKey, type StageNodeData } from './flow';

/** Tata letak diagram alur (React Flow): node per tahap dan garis antar tahap, untuk penyusun dan peta permohonan. */

const COL_W = 264; // kotak selebar 192, sisanya agar garis antar kotak terlihat (docs/28 A8)
const ROW_H = 92;
const PAD_X = 36;
const PAD_TOP = 52;
const PHASE_GAP = 70;

/**
 * Bangun node dan edge React Flow dari definisi. Posisi dari layout tersimpan bila ada,
 * selain itu dihitung otomatis per tingkat (kiri ke kanan), fase bertumpuk ke bawah.
 */
export function buildGraph(def: Definition, opts: {
    layout?: Layout | null; teams?: Record<string, { name: string; color: string }>; statuses?: Record<string, string>; issues?: Set<string>; packageNames?: Record<string, string>;
} = {}): { nodes: Node<StageNodeData>[]; edges: Edge[] } {
    const nodes: Node<StageNodeData>[] = [];
    const edges: Edge[] = [];
    let y = 0;
    const saved = opts.layout?.nodes ?? {};

    def.phases.forEach((phase, pi) => {
        const lv = levels(phase);
        const pk = phase.key;
        const byLevel: Record<number, StageDef[]> = {};
        phase.stages.forEach((s) => (byLevel[lv[s.key] ?? 1] ??= []).push(s));
        const maxLevel = Math.max(0, ...Object.values(lv));
        const konsLevel = maxLevel + 1;
        const rows = Math.max(1, (byLevel[0]?.length ?? 0) + 1, ...Object.entries(byLevel).filter(([l]) => l !== '0').map(([, v]) => v.length), (phase.gap_stages?.length ?? 0));
        const gapCols = phase.gap_stages?.length ? 1 : 0;
        const width = PAD_X * 2 + (konsLevel + 2 + gapCols) * COL_W - 60;
        const height = PAD_TOP + rows * ROW_H + 10;
        const groupId = `phase:${pk}`;
        nodes.push({
            id: groupId, type: 'phase', position: { x: 0, y }, data: { kind: 'entry', label: phase.name, phase: pk, sub: `Bagian ${pi + 1}`, openedBy: phase.opened_by } as StageNodeData,
            style: { width, height }, draggable: false, selectable: false,
        });
        const pos = (key: string, level: number, row: number) => saved[key] ?? { x: PAD_X + (level + 1) * COL_W, y: PAD_TOP + row * ROW_H };
        const status = (k: string) => opts.statuses?.[k];

        nodes.push({ id: entryKey(pk), type: 'stage', parentId: groupId, extent: 'parent', position: saved[entryKey(pk)] ?? { x: PAD_X, y: PAD_TOP }, draggable: false, connectable: true,
            data: { kind: 'entry', label: pi === 0 ? 'OPD mengajukan' : phase.opened_by === 'opd' ? (phase.opening_card?.title || 'Dibuka OPD') : 'Otomatis bila lulus', phase: pk } });
        nodes.push({ id: verKey(pk), type: 'stage', parentId: groupId, extent: 'parent', position: pos(verKey(pk), 0, 0), deletable: false,
            data: { kind: 'ver', label: 'Pemeriksaan berkas', sub: def.verification_mode === 'auto' && !phase.verify_always ? 'Diloloskan otomatis (darurat)' : needsVerification(def, phase) ? 'Tim Verifikasi' : 'Dilewati', phase: pk, status: status(verKey(pk)), stageKey: verKey(pk) } });
        edges.push(edge(entryKey(pk), verKey(pk), { fixed: true }));

        Object.entries(byLevel).forEach(([l, list]) => {
            const level = Number(l);
            list.forEach((s, i) => {
                const team = opts.teams?.[s.team];
                nodes.push({
                    id: s.key, type: 'stage', parentId: groupId, extent: 'parent', position: pos(s.key, level, level === 0 ? i + 1 : i),
                    data: { kind: 'team', label: s.name || 'Langkah baru', sub: s.type === 'opd' ? 'OPD mengisi data' : team?.name ?? 'Pilih tim', color: team?.color, optional: s.optional, phase: pk, status: status(s.key), issue: opts.issues?.has(s.key), stageKey: s.key },
                });
                afterOf(s).forEach((a) => {
                    if (a === '@start') edges.push(edge(entryKey(pk), s.key, {}));
                    else edges.push(edge(a === 'ver' ? verKey(pk) : a, s.key, {}));
                });
            });
        });

        // Konsolidasi menunggu semua tahap; garis otomatis dari tahap yang tidak ditunggu tahap lain.
        nodes.push({ id: konsKey(pk), type: 'stage', parentId: groupId, extent: 'parent', position: pos(konsKey(pk), konsLevel, 0), deletable: false,
            data: { kind: 'kons', label: phase.closing === 'team' ? 'Selesai (ditutup tim)' : 'Hasil akhir', sub: phase.result_label || 'Hasil akhir', phase: pk, status: status(konsKey(pk)), stageKey: konsKey(pk) } });
        const waitedOn = new Set(phase.stages.flatMap((s) => afterOf(s).map((a) => (a === 'ver' ? verKey(pk) : a))));
        const sinks = [verKey(pk), ...phase.stages.map((s) => s.key)].filter((k) => !waitedOn.has(k));
        sinks.forEach((k) => edges.push(edge(k, konsKey(pk), { auto: true })));

        (phase.gap_stages ?? []).forEach((s, i) => {
            const team = opts.teams?.[s.team];
            nodes.push({
                id: s.key, type: 'stage', parentId: groupId, extent: 'parent', position: saved[s.key] ?? { x: PAD_X + (konsLevel + 2) * COL_W - 10, y: PAD_TOP + i * ROW_H },
                data: { kind: 'team', label: s.name, sub: team?.name ?? s.team, color: team?.color, optional: s.optional, gap: true, phase: pk, status: status(s.key), stageKey: s.key },
            });
            edges.push(edge(konsKey(pk), s.key, { auto: true, label: 'masa jeda' }));
        });

        // Ukuran wadah fase mengikuti posisi tahap (termasuk posisi hasil geser manual).
        const kids = nodes.filter((n) => n.parentId === groupId);
        const w = Math.max(width, ...kids.map((n) => n.position.x + (n.data.kind === 'entry' ? 150 : 200) + PAD_X));
        const h = Math.max(height, ...kids.map((n) => n.position.y + 80 + 16));
        const group = nodes.find((n) => n.id === groupId)!;
        group.style = { width: w, height: h };

        const next = def.phases[pi + 1];
        if (next) edges.push({ ...edge(konsKey(pk), entryKey(next.key), { fixed: true }), type: 'smoothstep', label: next.opened_by === 'opd' ? 'dibuka OPD' : 'otomatis', style: { stroke: '#f5b83d', strokeWidth: 2, strokeDasharray: '6 4' } });
        y += h + PHASE_GAP;
    });
    return { nodes, edges };
}

function edge(source: string, target: string, o: { auto?: boolean; fixed?: boolean; label?: string }): Edge {
    return {
        id: `${source}->${target}`, source, target, type: 'smoothstep', label: o.label,
        deletable: !o.auto && !o.fixed, selectable: !o.auto && !o.fixed,
        animated: false,
        style: { stroke: '#475569' },
        labelStyle: { fontSize: 11, fill: '#64748b' }, labelBgStyle: { fill: '#f8fafc' },
        data: { auto: o.auto, fixed: o.fixed },
    };
}
