import type { CardComponent } from '@/types';

/** Tipe data editor paket layanan tim (sesuai PackageController::edit). */

export interface FieldDef { key: string; label: string; type: 'text' | 'textarea' | 'select' | 'catalog'; required?: boolean; options?: string[] }
export interface ItemDef { id?: number; name: string; description?: string | null; catalog_source?: string | null; fields: FieldDef[] }
export interface CardDef { id?: number; title: string; description?: string | null; kind: 'request' | 'info'; show_when: string; components: CardComponent[] }
export interface TemplateDef { id: number; name: string; version: number; file: string; url: string; own?: boolean; team?: string | null }

export const slug = (s: string) => s.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40) || 'isian';

/** Tukar elemen i dengan tetangganya (d = -1 naik, +1 turun). Indeks di luar batas → larik tetap. */
export const move = <T,>(arr: T[], i: number, d: number) => {
    const a = [...arr];
    const j = i + d;
    if (j < 0 || j >= a.length) return a;
    [a[i], a[j]] = [a[j], a[i]];
    return a;
};

/** Ganti elemen ke-i dengan hasil patch. */
export const patchAt = <T,>(arr: T[], i: number, patch: Partial<T>) => arr.map((x, n) => (n === i ? { ...x, ...patch } : x));

/** Kebutuhan tugas tim: apa yang dibutuhkan, bukan dari siapa. `from` = rujukan hasil kerja tim lain yang dipilih ("kodepaket:kunci"). */
export interface NeedDef { key: string; label: string; from?: string | null; kind?: 'data' | 'catalog'; catalog_source?: string | null; when?: 'submission' | 'stage_start' | null; legacy_item_id?: number | null }
/** Hasil kerja tim. `official` = untuk OPD (lampiran hasil resmi); selain itu untuk tim lain. `used_by` = tugas tim lain yang membutuhkannya. */
export interface WorkResult { key: string; label: string; required?: boolean; official?: boolean; used_by?: string[] }
/** Bagian tugas yang dibagi ke sub-tim: sub-tim pemegang dan hasil kerja yang dihasilkannya. */
export interface PartDef { key: string; name: string; team_id: number; outputs: string[] }
/** Sumber satu kebutuhan di satu langkah layanan aktif (dihitung server dari alur). */
export type NeedSource = { kind: 'tim'; team: string; stage: string } | { kind: 'opd' } | { kind: 'hilang' };
export interface UsageRow { service: string; stage: string; phase: string; sources: Record<string, NeedSource>; to_opd: string[] }
export interface MemberGroup { team: string; is_own: boolean; members: { id: number; name: string; role: string; active: boolean; manager: boolean }[] }

/** Kunci unik dari label (huruf kecil, garis bawah); diberi nomor bila sudah dipakai. */
export const uniqueKey = (taken: string[], label: string) => {
    const base = slug(label);
    let k = base;
    for (let n = 2; taken.includes(k); n++) k = `${base}_${n}`;
    return k;
};

/** Hasil kerja tugas tim lain yang bisa dipilih sebagai kebutuhan. */
export interface AvailableOutput { ref: string; label: string; package: string; team: string }
