import type { Issue } from '@/lib/flow-validate';
import type { CardComponent, Definition } from '@/types';

/** Bentuk gambar alur (definition.flow) dan hasil pemeriksaan server. Aturannya hanya ada di App\Workflow\Flow. */
export type BoxKind = 'start' | 'opd' | 'end' | 'team' | 'verif';
export interface FormDef { title?: string; description?: string | null; components: CardComponent[] }
export interface FlowBox {
    id: string; kind: BoxKind; x: number; y: number;
    /** Kotak tim. */
    team?: string; package?: string; name?: string; optional?: boolean; optional_hint?: string; stall_days?: number;
    /** Kotak OPD: formulir saat mengajukan/melanjutkan, formulir saat tim mulai, pilihan item, pembuka, penutup. */
    title?: string; description?: string; form?: FormDef; later?: FormDef; items?: number[];
    wait?: { remind_days?: number; deadline_days?: number }; result_label?: string; inventory_status?: string;
}
export interface FlowLine { from: string; to: string }
export interface Flow { teams?: string[]; nodes: FlowBox[]; edges: FlowLine[] }
export type FlowDefinition = Definition & { flow: Flow };
export type FlowIssue = Issue & { node?: string };

export interface Material { need: string; label: string; source: 'tim' | 'opd' | 'belum'; from?: string }
export interface Unasked { need: string; label: string; teams: string[] }
export interface Analysis {
    roles: Record<string, 'check' | 'result' | 'team'>;
    opd_roles?: Record<string, 'gate' | 'branch'>;
    materials: Record<string, Material[]>;
    unasked: Record<string, Unasked[]>;
    segments: { source: string; close: string; teams: string[]; opds?: string[]; checked: boolean }[];
}

/** Penanda Tim Verifikasi di daftar tim terpilih (bukan kode tim layanan). */
export const VERIF = '@verif';

export const boxTitle = (b: FlowBox) => (b.kind === 'start' ? 'OPD mengajukan' : b.kind === 'end' ? 'OPD menerima hasil' : b.kind === 'opd' ? b.title || 'OPD melanjutkan' : 'Tim Verifikasi');

export const nextId = (flow: Flow, prefix: string) => {
    let n = 1;
    while (flow.nodes.some((b) => b.id === `${prefix}${n}`)) n++;
    return `${prefix}${n}`;
};
export const patchBox = (flow: Flow, id: string, patch: Partial<FlowBox>): Flow => ({ ...flow, nodes: flow.nodes.map((b) => (b.id === id ? { ...b, ...patch } : b)) });
export const removeBox = (flow: Flow, id: string): Flow => ({ ...flow, nodes: flow.nodes.filter((b) => b.id !== id), edges: flow.edges.filter((e) => e.from !== id && e.to !== id) });
