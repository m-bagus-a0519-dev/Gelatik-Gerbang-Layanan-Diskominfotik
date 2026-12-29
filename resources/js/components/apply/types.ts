import { isVisible } from '@/lib/card-visibility';
import { isDisplay, type CardComponent, type CardValue } from '@/types';

/** Tipe data formulir pengajuan layanan (sesuai App\Support\ApplyFormPresenter) dan validasi per langkah di sisi klien. */

export interface ItemDef { id: number; name: string; description?: string; fields: { key: string; label: string; type: string; required?: boolean; options?: string[] }[]; catalog_source?: string | null }
export interface Group { stage_key: string; stage: string; team: string; package: string; description?: string; optional: boolean; items: ItemDef[] }
/** Kartu pengajuan: kartu layanan (id "s_<kunci>", service = true) atau kartu paket (id angka). */
export interface SubmissionCard { id: number | string; title: string; description?: string | null; team: string | null; service: boolean; components: CardComponent[] }
export interface CatalogEntry { id: number; label: string; app: string; opd: string }
export interface Chosen { uid: number; package_item_id: number; stage_key: string; data: Record<string, string> }
/** Data surat resmi dan kontak pemohon; hanya ada saat petugas mengajukan atas nama OPD (docs/20). */
export type LetterData = { number: string; date: string; file: File | null; contact_name: string; contact_email: string; contact_phone: string; signatory: string };
export const emptyLetter: LetterData = { number: '', date: '', file: null, contact_name: '', contact_email: '', contact_phone: '', signatory: '' };
export interface ApplyData {
    title: string; items: Chosen[];
    cards: Record<string, Record<string, CardValue>>;
    files: Record<string, Record<string, File>>;
    letter?: LetterData;
    /** Titipan dari bot yang dilanjutkan: berkas yang dipertahankan per kartu dan isian. */
    intake_id?: number;
    kept?: KeptFiles;
}
export type KeptFiles = Record<string, Record<string, { name: string; size: number }>>;
export interface IntakeData { id: number; ticket: string; title: string; items: Omit<Chosen, 'uid'>[]; cards: Record<string, Record<string, CardValue>>; files: KeptFiles }
/** Daftar katalog per sumber (data_api, aplikasi, aplikasi_opd). */
export type Catalogs = Record<string, CatalogEntry[]>;
/** Pertanyaan yang jawabannya menjadi judul permohonan, bila admin menandainya. */
export interface TitleFrom { card: string; key: string }
export const titleOf = (d: ApplyData, from?: TitleFrom | null): string => (from ? String(d.cards[from.card]?.[from.key] ?? '') : d.title);
export type StepKey = 'surat' | 'kartu' | 'item' | 'kirim';

/** Nilai awal isian otomatis (mis. nama pengaju) untuk kartu pengajuan. */
export function initialCardValues(cards: SubmissionCard[]): Record<string, Record<string, CardValue>> {
    const out: Record<string, Record<string, CardValue>> = {};
    cards.forEach((cd) => cd.components.forEach((c) => {
        if (c.initial) out[cd.id] = { ...out[cd.id], [c.key]: c.initial };
    }));
    return out;
}

/**
 * Pemeriksaan awal sebelum pindah langkah. Server tetap memeriksa ulang (SubmitServiceRequest);
 * ini hanya supaya OPD tahu kekurangannya lebih cepat. Mengembalikan peta galat (kosong = lolos).
 */
export function validateStep(key: StepKey, d: ApplyData, itemById: Record<number, ItemDef>, cards: SubmissionCard[], requireItems = false, askTitle = true): Record<string, string> {
    const e: Record<string, string> = {};
    if (key === 'surat' && d.letter) {
        const l = d.letter;
        if (!l.number.trim()) e['letter.number'] = 'Nomor surat wajib diisi.';
        if (!l.date) e['letter.date'] = 'Tanggal surat wajib diisi.';
        if (!l.file) e['letter.file'] = 'Pindaian surat wajib diunggah.';
        if (!l.contact_name.trim()) e['letter.contact_name'] = 'Nama kontak wajib diisi.';
        if (l.contact_email.trim() && !/^\S+@\S+\.\S+$/.test(l.contact_email.trim())) e['letter.contact_email'] = 'Alamat email tidak sah.';
        if (!l.contact_email.trim() && !l.contact_phone.trim()) e['letter.contact_email'] = 'Isi email atau nomor HP kontak.';
    }
    if (key === 'kartu' && askTitle && !d.title.trim()) e.title = 'Beri judul permohonan.';
    if (key === 'item') {
        if (requireItems && !d.items.length) e.items = 'Pilih minimal satu kebutuhan.';
        d.items.forEach((c) => itemById[c.package_item_id]?.fields.forEach((f) => {
            if (f.required && !c.data[f.key]) e[`item.${c.uid}.${f.key}`] = `${f.label} wajib diisi.`;
        }));
    }
    if (key === 'kartu') {
        cards.forEach((cd) => cd.components.forEach((c) => {
            if (!c.required || isDisplay(c) || !isVisible(c, cd.components, d.cards[cd.id] ?? {})) return;
            const v = d.cards[cd.id]?.[c.key];
            const has = c.type === 'upload' ? !!d.files[cd.id]?.[c.key] || !!d.kept?.[cd.id]?.[c.key] : Array.isArray(v) ? v.length > 0 : v !== undefined && v !== '';
            if (!has) e[`card.${cd.id}.${c.key}`] = `${c.label} wajib ${c.type === 'upload' ? 'diunggah' : 'diisi'}.`;
        }));
    }
    return e;
}
