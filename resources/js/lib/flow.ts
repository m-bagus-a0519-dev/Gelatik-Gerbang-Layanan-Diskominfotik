import type { CardComponent, Definition, PhaseDef, StageDef } from '@/types';

/**
 * Pembantu definisi alur di frontend: kunci node, tipe bersama, kolom mode langkah, dan kunci unik.
 * Tata letak diagram ada di flow-graph.ts; pemeriksaan sebelum terbit ada di flow-validate.ts.
 */

export const verKey = (phase: string) => `${phase}.ver`;
export const konsKey = (phase: string) => `${phase}.kons`;
export const entryKey = (phase: string) => `${phase}.entry`;

/** Keluaran paket: dilampirkan tim saat tahap selesai; official = ikut hasil resmi. */
export interface OutputDef { key: string; label: string; required?: boolean; official?: boolean }

/** Ringkasan paket untuk penyusun: item dan kartu (beserta komponen) untuk kartu layanan dan penawaran item. */
export interface PackageInfo {
    id?: number; code: string; name: string; description?: string | null; items: number;
    item_list: { id: number; name: string; description?: string | null; /** Isian yang dijawab OPD bila memilih item ini. */ asks?: string[] }[];
    outputs: OutputDef[]; inputs: string[]; version: number;
    /** Tulisan tim: yang perlu diketahui dari OPD, dan yang harus ada sebelum dikerjakan (docs/28 R0). */
    request_detail?: string | null; request_mark?: string | null; /** Formulir tugas yang sudah menanyakan semua permintaannya sendiri. */ asked_by?: string | null; requirements?: string | null;
    cards: { id: number; title: string; description?: string | null; kind: string; show_when: string; components: CardComponent[] }[];
}

export interface TeamInfo {
    code: string; name: string; full_name: string; color: string; admins: number; parent?: string | null;
    packages: PackageInfo[];
}

export interface StageNodeData extends Record<string, unknown> {
    kind: 'entry' | 'ver' | 'kons' | 'team';
    label: string;
    sub?: string;
    color?: string;
    optional?: boolean;
    gap?: boolean;
    status?: string;
    issue?: boolean;
    phase: string;
    stageKey?: string;
    openedBy?: string;
}

/** Normalisasi "after" sebuah tahap ke kunci lokal fase: 'ver' / '@start' / kunci tahap. */
export const afterOf = (s: StageDef) => (s.after && s.after.length ? s.after : ['ver']);

/** Tingkat (kolom) setiap tahap: 0 = bersamaan dengan verifikasi, 1 = setelah verifikasi, dst. */
export function levels(phase: PhaseDef): Record<string, number> {
    const byKey = Object.fromEntries(phase.stages.map((s) => [s.key, s]));
    const memo: Record<string, number> = {};
    const visiting = new Set<string>();
    const lv = (key: string): number => {
        if (key === 'ver' || key === '@start') return 0;
        if (memo[key] !== undefined) return memo[key];
        const s = byKey[key];
        if (!s || visiting.has(key)) return 1;
        visiting.add(key);
        const after = afterOf(s);
        const v = after.includes('@start') && after.length === 1 ? 0 : Math.max(...after.map((a) => (a === '@start' ? 0 : lv(a) + 1)));
        visiting.delete(key);
        memo[key] = Math.max(0, v);
        return memo[key];
    };
    phase.stages.forEach((s) => lv(s.key));
    return memo;
}

/** Kolom untuk mode langkah. Kolom 0 berisi Verifikasi + tahap "saat pengajuan". */
export function columns(phase: PhaseDef): { stages: StageDef[]; custom: Set<string> }[] {
    const lv = levels(phase);
    const max = Math.max(1, ...Object.values(lv));
    const cols = Array.from({ length: max + 1 }, () => ({ stages: [] as StageDef[], custom: new Set<string>() }));
    phase.stages.forEach((s) => cols[lv[s.key] ?? 1].stages.push(s));
    cols.forEach((col, i) => {
        col.stages.forEach((s) => {
            const after = [...afterOf(s)].sort().join(',');
            const expected = i === 0 ? '@start' : i === 1 ? 'ver' : cols[i - 1].stages.map((x) => x.key).sort().join(',');
            if (after !== expected) col.custom.add(s.key);
        });
    });
    while (cols.length > 2 && cols[cols.length - 1].stages.length === 0) cols.pop();
    return cols;
}

/** Pindahkan tahap ke kolom tertentu: atur ulang "after" sesuai kolom sebelumnya. */
export function moveToColumn(phase: PhaseDef, key: string, col: number): PhaseDef {
    const cols = columns(phase);
    let after: string[];
    if (col <= 0) after = ['@start'];
    else if (col === 1) after = ['ver'];
    else after = (cols[col - 1]?.stages ?? []).map((s) => s.key).filter((k) => k !== key);
    if (col > 1 && after.length === 0) after = ['ver'];
    // Tahap lain yang menunggu tahap ini tetap; cegah lingkaran sederhana
    const stages = phase.stages.map((s) => (s.key === key ? { ...s, after } : s));
    return { ...phase, stages: stages.map((s) => (s.key !== key && (s.after ?? []).includes(key) && after.includes(s.key) ? { ...s, after: (s.after ?? []).filter((a) => a !== key) } : s)) };
}

/** Kunci tahap baru yang belum dipakai di seluruh layanan, dibentuk dari nama. */
export function uniqueKey(def: Definition, base: string): string {
    const all = new Set(def.phases.flatMap((p) => [...p.stages, ...(p.gap_stages ?? [])].map((s) => s.key)));
    const slug = base.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 30) || 'tahap';
    let k = slug;
    let i = 2;
    while (all.has(k)) k = `${slug}_${i++}`;
    return k;
}

/** Sakelar fitur yang memengaruhi tampilan alur; diisi halaman penyusun dari props bersama "features". */
let flowFeatures: string[] = [];
export const setFlowFeatures = (f: string[]) => { flowFeatures = f; };
export const flowFeature = (key: string) => flowFeatures.includes(key);

/** Apakah fase diperiksa Tim Verifikasi (cermin Definition::needsVerification). */
export function needsVerification(def: Definition, phase: PhaseDef): boolean {
    if (phase.verify_always) return true;
    if (def.verification_mode === 'auto' || phase.verify === false) return false;
    if (phase.verify || phase.service_cards === undefined || (phase.ver_cards ?? []).length) return true;
    if (phase.service_cards.some((c) => c.components.some((x) => x.verify))) return true;
    return phase.stages.some((s) => s.optional && (!s.optional_field || !flowFeature('opsional_ikut_isian')));
}
