import type { PhaseDef } from '@/types';
import { afterOf } from './flow';

/**
 * Pemeriksaan alur sebelum terbit dijalankan di server saja (DefinitionValidator dan turunannya), dipanggil penyusun
 * lewat useIssues. Di peramban hanya tersisa tipe masalah dan cek garis melingkar saat menarik garis di diagram,
 * karena harus seketika.
 */

/** Masalah pemeriksaan. level "warning" = peringatan yang tidak menahan terbit; card = kunci kartu layanan. */
export interface Issue { phase?: string; stage?: string; card?: string; level?: 'error' | 'warning'; message: string }

/** Hanya masalah yang menahan terbit. */
export const blocking = (issues: Issue[]) => issues.filter((i) => i.level !== 'warning');

/** Apakah garis source → target membuat alur melingkar di fase itu. */
export function wouldCycle(p: PhaseDef, source: string, target: string): boolean {
    const after: Record<string, string[]> = Object.fromEntries(p.stages.map((s) => [s.key, afterOf(s)]));
    const stack = [source];
    const seen = new Set<string>();
    while (stack.length) {
        const n = stack.pop()!;
        if (n === target) return true;
        if (seen.has(n)) continue;
        seen.add(n);
        (after[n] ?? []).forEach((a) => stack.push(a));
    }
    return false;
}
