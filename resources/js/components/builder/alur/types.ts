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
    /** Kotak OPD: formulir saat mengajukan/melanjutkan, pilihan item, pembuka, penutup. later: hanya di versi terbit lama. */
    /** auto: hasil dikirim lalu bagian berikutnya langsung berjalan, tanpa menunggu OPD. phase_name: nama bagian sesudah kotak ini. */
    /** new_phase: pilihan "Kirim hasil dulu, lalu mulai bagian baru"; tanpa ini kotak OPD di tengah hanya meminta data. */
    auto?: boolean; new_phase?: boolean; phase_name?: string;
    title?: string; description?: string; form?: FormDef; later?: FormDef; items?: number[];
    wait?: { remind_days?: number; deadline_days?: number }; result_label?: string; inventory_status?: string;
}
export interface FlowLine { from: string; to: string }
/** emergency: layanan darurat, tim teknis bekerja sambil berkas diperiksa. front_forms: formulir lama milik tugas sudah dipindah ke formulir OPD. notes: catatan pengubahan dari penyusun lama. matched: permintaan tugas yang sudah dicocokkan admin (kode tugas => request_mark). */
export interface Flow { teams?: string[]; nodes: FlowBox[]; edges: FlowLine[]; emergency?: boolean; front_forms?: boolean; matched?: Record<string, string>; notes?: { node: string; text: string }[] }
/** Identitas layanan di katalog OPD. */
export interface ServiceMeta { name: string; description?: string | null; keywords?: string | null; estimate_label?: string | null; category?: string | null; icon?: string | null }
export type FlowDefinition = Definition & { flow: Flow };
export type FlowIssue = Issue & { node?: string };

export interface Analysis {
    roles: Record<string, 'check' | 'result' | 'team'>;
    opd_roles?: Record<string, 'gate' | 'branch'>;
    segments: { source: string; close: string; teams: string[]; opds?: string[]; check?: string | null; checked: boolean }[];
}

/** Penanda Tim Verifikasi di daftar tim terpilih (bukan kode tim layanan). */
export const VERIF = '@verif';

export const boxTitle = (b: FlowBox) => (b.kind === 'start' ? 'OPD mengajukan' : b.kind === 'end' ? 'OPD menerima hasil' : b.kind === 'opd' ? (b.auto ? b.phase_name || 'Lanjut otomatis' : b.title || (b.new_phase ? 'OPD melanjutkan' : 'Minta data OPD')) : 'Tim Verifikasi');

export const nextId = (flow: Flow, prefix: string) => {
    let n = 1;
    while (flow.nodes.some((b) => b.id === `${prefix}${n}`)) n++;
    return `${prefix}${n}`;
};
export const patchBox = (flow: Flow, id: string, patch: Partial<FlowBox>): Flow => ({ ...flow, nodes: flow.nodes.map((b) => (b.id === id ? { ...b, ...patch } : b)) });
