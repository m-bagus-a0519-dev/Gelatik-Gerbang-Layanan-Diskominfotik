/** Bentuk data pemberitahuan kegiatan dari AnnouncementController. */
export interface AnnouncementRow {
    id: number;
    kind: string;
    kind_label: string;
    title: string;
    sender: string;
    created_by: string | null;
    starts_on: string | null;
    ends_on: string | null;
    needs_ack: boolean;
    cancelled: boolean;
    created_at: string;
    target_count: number | null;
    ack_count: number | null;
    acknowledged: boolean | null;
    can_ack: boolean;
}

export interface AnnouncementTarget {
    id: number;
    name: string;
    short: string | null;
    acknowledged_at: string | null;
    acknowledged_by: string | null;
}

export const kindTone: Record<string, 'amber' | 'sky' | 'violet' | 'slate'> = {
    pemeriksaan: 'violet',
    pemeliharaan: 'amber',
    tindak_lanjut: 'sky',
    informasi: 'slate',
};

const df = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const d = (s: string) => df.format(new Date(`${s}T00:00:00`));

/** "12 Des 2026" atau "12 Des 2026 – 14 Des 2026"; kosong bila tanpa jadwal. */
export function period(a: { starts_on: string | null; ends_on: string | null }): string {
    if (!a.starts_on) return '';
    return a.ends_on && a.ends_on !== a.starts_on ? `${d(a.starts_on)} – ${d(a.ends_on)}` : d(a.starts_on);
}
