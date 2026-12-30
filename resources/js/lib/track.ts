import type { StageData } from '@/components/request/types';
import type { Definition, StageDef } from '@/types';
import { afterOf, entryKey, konsKey, levels, verKey } from './flow';

/**
 * Model progress bar permohonan: setiap tahap jadi satu titik di kolom sesuai urutannya dalam alur, dan tahap
 * paralel (kolom yang sama) tampil bertumpuk. Dihitung dari definisi alur dan status tahap; tidak menyimpan apa pun.
 */

export type TrackKind = 'start' | 'ver' | 'team' | 'kons' | 'gap';

export interface TrackNode {
    key: string;
    kind: TrackKind;
    label: string;
    team?: string;
    teamColor?: string;
    phase: string;
    phaseName: string;
    status: string;
    optional: boolean;
    col: number;
    row: number;
    stage?: StageData;
}

export interface TrackEdge { from: string; to: string; auto: boolean }

export interface TrackModel {
    nodes: TrackNode[];
    edges: TrackEdge[];
    cols: number;
    rows: number;
    phases: { key: string; name: string; fromCol: number; toCol: number }[];
}

/** Status yang dianggap "sedang berjalan" dan dipilih otomatis saat halaman dibuka. */
export const ACTIVE_STATUSES = ['in_progress', 'waiting_opd', 'ready', 'review'];

export function buildTrack(def: Definition, stages: StageData[], teamNames: Record<string, string> = {}): TrackModel {
    const byKey = Object.fromEntries(stages.map((s) => [s.key, s]));
    const nodes: TrackNode[] = [];
    const edges: TrackEdge[] = [];
    const phases: TrackModel['phases'] = [];
    const rowCount: Record<number, number> = {};
    const place = (col: number) => {
        const row = rowCount[col] ?? 0;
        rowCount[col] = row + 1;
        return row;
    };
    let offset = 0;
    let prevKonsStatus = 'done';

    def.phases.forEach((ph) => {
        const lv = levels(ph);
        const maxLv = Math.max(0, ...Object.values(lv));
        const konsCol = offset + maxLv + 2;
        const fromCol = offset;
        const sub = (key: string) => byKey[key]?.status ?? 'waiting';
        const phaseNode = (n: Omit<TrackNode, 'phase' | 'phaseName' | 'row' | 'optional'> & { optional?: boolean }) =>
            nodes.push({ ...n, phase: ph.key, phaseName: ph.name, row: place(n.col), optional: n.optional ?? false });

        phaseNode({ key: entryKey(ph.key), kind: 'start', label: entryLabel(def, ph), status: prevKonsStatus, col: offset });
        phaseNode({ key: verKey(ph.key), kind: 'ver', label: 'Verifikasi berkas', team: 'Tim Verifikasi', status: sub(verKey(ph.key)), col: offset + 1, stage: byKey[verKey(ph.key)] });
        edges.push({ from: entryKey(ph.key), to: verKey(ph.key), auto: false });

        ph.stages.forEach((s: StageDef) => {
            const st = byKey[s.key];
            phaseNode({
                key: s.key, kind: 'team', label: s.name || 'Langkah baru', team: st?.type === 'opd' ? 'OPD' : (st?.team.name ?? teamNames[s.team ?? ''] ?? s.team), teamColor: st?.type === 'opd' ? 'sky' : st?.team.color,
                status: st?.status ?? 'waiting', optional: s.optional, col: offset + 1 + (lv[s.key] ?? 1), stage: st,
            });
            afterOf(s).forEach((a) => edges.push({ from: a === '@start' ? entryKey(ph.key) : a === 'ver' ? verKey(ph.key) : a, to: s.key, auto: false }));
        });

        phaseNode({ key: konsKey(ph.key), kind: 'kons', label: 'Hasil akhir', team: ph.result_label || 'Hasil akhir', status: sub(konsKey(ph.key)), col: konsCol, stage: byKey[konsKey(ph.key)] });
        const waitedOn = new Set(ph.stages.flatMap((s) => afterOf(s).map((a) => (a === 'ver' ? verKey(ph.key) : a))));
        [verKey(ph.key), ...ph.stages.map((s) => s.key)].filter((k) => !waitedOn.has(k))
            .forEach((k) => edges.push({ from: k, to: konsKey(ph.key), auto: true }));

        (ph.gap_stages ?? []).forEach((s) => {
            const st = byKey[s.key];
            phaseNode({ key: s.key, kind: 'gap', label: s.name, team: st?.team.name ?? s.team, teamColor: st?.team.color, status: st?.status ?? 'waiting', optional: s.optional, col: konsCol + 1, stage: st });
            edges.push({ from: konsKey(ph.key), to: s.key, auto: true });
        });

        const width = maxLv + 3 + (ph.gap_stages?.length ? 1 : 0);
        phases.push({ key: ph.key, name: ph.name, fromCol, toCol: offset + width - 1 });
        prevKonsStatus = sub(konsKey(ph.key));
        offset += width;
    });

    // Sambungan antar fase: hasil konsolidasi fase sebelumnya membuka fase berikutnya.
    def.phases.slice(1).forEach((ph, i) => edges.push({ from: konsKey(def.phases[i].key), to: entryKey(ph.key), auto: false }));

    // Nomor langkah dan tombol Berikutnya mengikuti letak di diagram, bukan urutan pembuatan kotak.
    nodes.sort((a, b) => a.col - b.col || a.row - b.row);
    return { nodes, edges, cols: offset, rows: Math.max(1, ...Object.values(rowCount)), phases };
}

function entryLabel(def: Definition, ph: Definition['phases'][number]): string {
    if (ph === def.phases[0]) return 'Pengajuan OPD';
    if (ph.opened_by === 'opd') return ph.opening_card?.title || 'Dibuka OPD';
    return 'Otomatis';
}
