import type { CardComponent } from '@/types';

/** Nilai bentuk simpan untuk ya/tidak (cermin CardValueRules::normalize jenis toggle). */
const asBool = (v: unknown) => (v === true || v === 1 || v === '1' || v === 'true' ? true : v === false || v === 0 || v === '0' || v === 'false' ? false : null);

/**
 * Isian bersyarat (F-7): tampil hanya bila isian lain di kartu yang sama bernilai tertentu. Cermin CardValueRules::visible.
 * Isian tersembunyi tidak wajib dan tidak dikirim.
 */
export function isVisible(c: CardComponent, all: CardComponent[], values: Record<string, unknown>): boolean {
    const cond = c.show_if;
    if (!cond?.key) return true;
    const src = all.find((x) => x.key === cond.key);
    if (!src || !isVisible(src, all.filter((x) => x.key !== c.key), values)) return false;
    const v = values[cond.key];
    if (src.type === 'toggle') return asBool(v) !== null && asBool(v) === asBool(cond.value);
    if (Array.isArray(v)) return v.includes(cond.value as string);
    return v === cond.value;
}
