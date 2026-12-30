import type { CardData } from '@/components/request/types';
import type { CardComponent } from '@/types';
import type { CardDef } from './types';

/**
 * Mengubah definisi kartu di editor menjadi data yang dibaca CardBlock, supaya pratinjau sama persis
 * dengan tampilan di halaman permohonan. Hanya dipakai pratinjau; tidak menyentuh data sungguhan.
 */

export type PreviewView = 'opd' | 'tim';
export type PreviewState = 'belum' | 'sudah';

/** Isian contoh untuk setiap jenis komponen (dipakai saat kondisi "Sudah dikirim"). */
export function sampleValue(c: CardComponent): unknown {
    switch (c.type) {
        case 'note': return 'Contoh isian catatan dari OPD.';
        case 'text': return 'Contoh isian singkat';
        case 'choice': return c.options?.[0] ?? '';
        case 'multi': return (c.options ?? []).slice(0, 2);
        case 'date': return '2026-12-15';
        case 'time': return '09:00';
        case 'email': return 'nama@contoh.go.id';
        case 'number': return c.min ?? 1;
        case 'url': return 'https://contoh.lampungprov.go.id';
        case 'toggle': return true;
        case 'table': return [Object.fromEntries((c.columns ?? []).map((col) => [col.key, col.type === 'number' ? '1' : col.type === 'date' ? '2026-12-15' : `Contoh ${col.label.toLowerCase()}`]))];
        case 'upload': return { name: 'contoh-berkas.pdf', url: '#', size: 245_000 };
        default: return undefined;
    }
}

export function buildPreviewCard(card: CardDef, team: { name: string; color: string }, view: PreviewView, state: PreviewState): CardData {
    const sudah = state === 'sudah';
    const isInfo = card.kind === 'info';
    const now = new Date().toISOString();

    return {
        id: 0,
        title: card.title || 'Formulir baru',
        description: card.description,
        kind: card.kind,
        purpose: 'card',
        status: isInfo ? 'closed' : sudah ? 'responded' : 'open',
        info_status: isInfo && sudah ? 'berhasil' : null,
        message: isInfo && sudah ? 'Contoh pesan dari tim.' : null,
        stage: { key: 'pratinjau', name: 'Nama langkah', phase: '', team: team.name, color: team.color, type: 'team' },
        components: card.components.map((c) => ({
            ...c,
            template: c.template_id ? { name: 'Template dokumen', url: '#' } : null,
            value: sudah ? sampleValue(c) : undefined,
        })),
        can_respond: view === 'opd' && !isInfo && !sudah,
        responded_at: sudah ? now : null,
        created_at: now,
    };
}
