import type { ApplyData, Chosen, Group, LetterData, SubmissionCard } from '@/components/apply/types';

/**
 * Isian formulir pengajuan yang belum terkirim, disimpan di tab ini saja (sessionStorage) dan hilang saat tab ditutup,
 * permohonan terkirim, atau pengguna keluar. Berkas dan isian rahasia tidak pernah disimpan.
 * Kunci memuat ID akun, jadi isian tidak terbuka oleh akun lain di komputer yang sama.
 */
const PREFIX = 'isian-pengajuan:';

export interface ApplyDraft { title: string; items: Chosen[]; cards: ApplyData['cards']; letter?: Omit<LetterData, 'file'> }

const snapshot = (d: ApplyData, cards: SubmissionCard[]): ApplyDraft => ({
    title: d.title, items: d.items, cards: savable(d.cards, cards), ...(d.letter ? { letter: withoutFile(d.letter) } : {}),
});

const withoutFile = ({ file: _file, ...rest }: LetterData) => rest;

/** Hanya isian yang masih ada di formulir dan tidak bertanda rahasia. */
function savable(values: ApplyData['cards'], cards: SubmissionCard[]): ApplyData['cards'] {
    return Object.fromEntries(cards.map((cd) => {
        const keys = cd.components.filter((c) => !c.secret).map((c) => c.key);
        return [cd.id, Object.fromEntries(Object.entries(values?.[cd.id] ?? {}).filter(([k]) => keys.includes(k)))];
    }));
}

/** Simpan bila sudah berbeda dari isi awal; formulir yang kembali kosong menghapus simpanannya. */
export function saveDraft(key: string, data: ApplyData, blank: ApplyData, cards: SubmissionCard[]): void {
    try {
        const now = JSON.stringify(snapshot(data, cards));
        if (now === JSON.stringify(snapshot(blank, cards))) sessionStorage.removeItem(PREFIX + key);
        else sessionStorage.setItem(PREFIX + key, now);
    } catch {
        // Penyimpanan penuh atau diblokir: formulir tetap jalan tanpa simpanan.
    }
}

export function readDraft(key: string, cards: SubmissionCard[], groups: Group[]): ApplyDraft | null {
    try {
        const d = JSON.parse(sessionStorage.getItem(PREFIX + key) ?? 'null') as ApplyDraft | null;
        if (!d) return null;
        // Kebutuhan yang tidak lagi ditawarkan (layanan diterbitkan ulang) dibuang; uid negatif agar tidak bentrok dengan yang baru.
        const items = (d.items ?? []).filter((i) => groups.some((g) => g.stage_key === i.stage_key && g.items.some((x) => x.id === i.package_item_id)));
        return { ...d, title: d.title ?? '', items: items.map((i, n) => ({ ...i, uid: -(n + 1) })), cards: savable(d.cards, cards) };
    } catch {
        return null;
    }
}

export function forgetDraft(key: string): void {
    try {
        sessionStorage.removeItem(PREFIX + key);
    } catch { /* diabaikan */ }
}

export function clearDrafts(): void {
    try {
        Object.keys(sessionStorage).filter((k) => k.startsWith(PREFIX)).forEach((k) => sessionStorage.removeItem(k));
    } catch { /* diabaikan */ }
}
