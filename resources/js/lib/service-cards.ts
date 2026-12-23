import { isDisplay, type Definition } from '@/types';

/** Aturan tampilan kartu layanan di penyusun dan uji jalan (pemeriksaan sebelum terbit ada di server). */

/** Isian baku yang tersedia dari fase pertama sampai fase ini (cermin Definition::fieldsUpTo). */
export function fieldsUpTo(def: Definition, phaseKey: string): string[] {
    const out = new Set<string>();
    for (const p of def.phases) {
        (p.service_cards ?? []).forEach((c) => c.components.forEach((x) => x.field && out.add(x.field)));
        if (p.key === phaseKey) break;
    }
    return [...out];
}

/** Kartu paket tertutup kartu layanan (cermin ServiceCards::covers). */
export function covers(fields: string[], components: { type: string; required?: boolean; field?: string | null }[]): boolean {
    const inputs = components.filter((c) => !isDisplay(c));
    if (!inputs.length || !fields.length) return false;
    const ok = (c: { field?: string | null }) => !!c.field && fields.includes(c.field);
    return inputs.every((c) => !c.required || ok(c)) && inputs.some(ok);
}
