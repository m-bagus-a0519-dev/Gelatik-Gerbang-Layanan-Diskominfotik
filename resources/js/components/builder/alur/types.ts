import type { Issue } from '@/lib/flow-validate';
import type { CardComponent, Definition } from '@/types';

/** Bentuk gambar alur (definition.flow) dan hasil pemeriksaan server. Aturannya hanya ada di App\Workflow\Flow. */
export type BoxKind = 'start' | 'opd' | 'end' | 'team' | 'verif';
/** key: kunci formulir dari penyusun lama, dipakai bot; dibiarkan apa adanya. */
export interface FormDef { key?: string; title?: string; description?: string | null; components: CardComponent[] }
export interface FlowBox {
    id: string; kind: BoxKind; x: number; y: number;
    /** Kotak tim. */
    team?: string; package?: string; name?: string; optional?: boolean; optional_hint?: string; optional_field?: string; stall_days?: number;
    /** Kotak OPD: formulir saat mengajukan/melanjutkan, formulir saat tim mulai, pilihan item, pembuka, penutup. */
    /** auto: hasil dikirim lalu bagian berikutnya langsung berjalan, tanpa menunggu OPD. phase_name: nama bagian sesudah kotak ini. */
    auto?: boolean; phase_name?: string;
    title?: string; description?: string; form?: FormDef; later?: FormDef; items?: number[];
    wait?: { remind_days?: number; deadline_days?: number }; result_label?: string; inventory_status?: string;
}
export interface FlowLine { from: string; to: string }
/** emergency: layanan darurat, berkas tidak diperiksa dulu. notes: catatan pengubahan dari penyusun lama. */
export interface Flow { teams?: string[]; nodes: FlowBox[]; edges: FlowLine[]; emergency?: boolean; notes?: { node: string; text: string }[] }
/** Identitas layanan di katalog OPD. */
export interface ServiceMeta { name: string; description?: string | null; category?: string | null; icon?: string | null }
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

export const boxTitle = (b: FlowBox) => (b.kind === 'start' ? 'OPD mengajukan' : b.kind === 'end' ? 'OPD menerima hasil' : b.kind === 'opd' ? (b.auto ? b.phase_name || 'Lanjut otomatis' : b.title || 'OPD melanjutkan') : 'Tim Verifikasi');

export const nextId = (flow: Flow, prefix: string) => {
    let n = 1;
    while (flow.nodes.some((b) => b.id === `${prefix}${n}`)) n++;
    return `${prefix}${n}`;
};
export const patchBox = (flow: Flow, id: string, patch: Partial<FlowBox>): Flow => ({ ...flow, nodes: flow.nodes.map((b) => (b.id === id ? { ...b, ...patch } : b)) });
export const removeBox = (flow: Flow, id: string): Flow => ({ ...flow, nodes: flow.nodes.filter((b) => b.id !== id), edges: flow.edges.filter((e) => e.from !== id && e.to !== id) });
