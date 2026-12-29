import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

const dtf = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const dtt = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export const formatDate = (s?: string | null) => (s ? dtf.format(new Date(s)) : '—');
export const formatDateTime = (s?: string | null) => (s ? dtt.format(new Date(s)) : '—');

export function timeAgo(s?: string | null): string {
    if (!s) return '—';
    const diff = (Date.now() - new Date(s).getTime()) / 1000;
    if (diff < 60) return 'baru saja';
    if (diff < 3600) return `${Math.floor(diff / 60)} menit lalu`;
    if (diff < 86400) return `${Math.floor(diff / 3600)} jam lalu`;
    if (diff < 86400 * 7) return `${Math.floor(diff / 86400)} hari lalu`;
    return formatDate(s);
}

export const initials = (name: string) =>
    name.replace(/^(dr|drs|ir)\.?\s+/i, '').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase();

export const fileSize = (n: number) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);

/** Warna tim (disimpan sebagai nama di tabel teams.color). */
export const teamColor: Record<string, { dot: string; soft: string; text: string; ring: string; solid: string }> = {
    sky: { dot: 'bg-sky-500', soft: 'bg-sky-50', text: 'text-sky-700', ring: 'ring-sky-200', solid: '#0ea5e9' },
    violet: { dot: 'bg-violet-500', soft: 'bg-violet-50', text: 'text-violet-700', ring: 'ring-violet-200', solid: '#8b5cf6' },
    amber: { dot: 'bg-amber-500', soft: 'bg-amber-50', text: 'text-amber-700', ring: 'ring-amber-200', solid: '#f59e0b' },
    emerald: { dot: 'bg-emerald-500', soft: 'bg-emerald-50', text: 'text-emerald-700', ring: 'ring-emerald-200', solid: '#10b981' },
    teal: { dot: 'bg-teal-500', soft: 'bg-teal-50', text: 'text-teal-700', ring: 'ring-teal-200', solid: '#14b8a6' },
    rose: { dot: 'bg-rose-500', soft: 'bg-rose-50', text: 'text-rose-700', ring: 'ring-rose-200', solid: '#f43f5e' },
    indigo: { dot: 'bg-indigo-500', soft: 'bg-indigo-50', text: 'text-indigo-700', ring: 'ring-indigo-200', solid: '#6366f1' },
    slate: { dot: 'bg-slate-500', soft: 'bg-slate-100', text: 'text-slate-700', ring: 'ring-slate-200', solid: '#64748b' },
};
export const tc = (c?: string) => teamColor[c ?? 'slate'] ?? teamColor.slate;

/** Status permohonan */
export const requestStatus: Record<string, { label: string; tone: Tone }> = {
    draft: { label: 'Draf', tone: 'slate' },
    verifikasi: { label: 'Verifikasi berkas', tone: 'violet' },
    perbaikan: { label: 'Perbaikan berkas', tone: 'amber' },
    diproses: { label: 'Diproses tim', tone: 'brand' },
    jeda: { label: 'Jeda: menunggu OPD melanjutkan', tone: 'amber' },
    selesai: { label: 'Selesai', tone: 'green' },
    ditolak: { label: 'Ditolak', tone: 'red' },
    dibatalkan: { label: 'Dibatalkan', tone: 'slate' },
    tidak_dilanjutkan: { label: 'Tidak dilanjutkan', tone: 'slate' },
};

/** Status tahap */
export const stageStatus: Record<string, { label: string; tone: Tone; color: string }> = {
    waiting: { label: 'Menunggu', tone: 'slate', color: '#cbd5e1' },
    ready: { label: 'Siap dikerjakan', tone: 'violet', color: '#8b5cf6' },
    in_progress: { label: 'Dikerjakan', tone: 'brand', color: '#3557ee' },
    waiting_opd: { label: 'Menunggu OPD', tone: 'amber', color: '#f59e0b' },
    review: { label: 'Ditinjau ulang', tone: 'red', color: '#f43f5e' },
    done: { label: 'Selesai', tone: 'green', color: '#10b981' },
    skipped: { label: 'Dilewati', tone: 'slate', color: '#e2e8f0' },
    stopped: { label: 'Dihentikan', tone: 'slate', color: '#94a3b8' },
};

export type Tone = 'slate' | 'brand' | 'violet' | 'amber' | 'green' | 'red' | 'sky' | 'gold';

export const toneClass: Record<Tone, string> = {
    slate: 'bg-slate-100 text-slate-700 ring-slate-200',
    brand: 'bg-brand-50 text-brand-700 ring-brand-200',
    violet: 'bg-violet-50 text-violet-700 ring-violet-200',
    amber: 'bg-amber-50 text-amber-800 ring-amber-200',
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    red: 'bg-rose-50 text-rose-700 ring-rose-200',
    sky: 'bg-sky-50 text-sky-700 ring-sky-200',
    gold: 'bg-gold-50 text-gold-600 ring-gold-200',
};
export const toneDot: Record<Tone, string> = {
    slate: 'bg-slate-400', brand: 'bg-brand-500', violet: 'bg-violet-500', amber: 'bg-amber-500', green: 'bg-emerald-500', red: 'bg-rose-500', sky: 'bg-sky-500', gold: 'bg-gold-500',
};

export const showWhenLabel: Record<string, string> = {
    submission: 'Saat pengajuan', stage_start: 'Saat langkah mulai', manual: 'Dimunculkan manual', complete: 'Saat langkah selesai',
};
export const componentLabel: Record<string, string> = {
    note: 'Isian panjang', text: 'Isian singkat', upload: 'Unggah file', choice: 'Pilih satu', multi: 'Pilih beberapa',
    date: 'Tanggal', time: 'Jam', number: 'Angka', url: 'Tautan (URL)', email: 'Email', toggle: 'Ya / tidak', table: 'Tabel isian', heading: 'Judul bagian', info: 'Teks info',
};
export const openedByLabel: Record<string, string> = { submission: 'Dibuka oleh pengajuan', opd: 'Dibuka OPD', auto: 'Otomatis bila lulus' };

/** Nama sapaan: kata pertama yang bukan gelar ("dr. Arif Gunawan" → "Arif", "Ir. H. Budi" → "Budi"). */
export function firstName(name: string): string {
    const words = name.trim().split(/\s+/);
    return words.find((w) => !/\.$/.test(w) && !/^(dr|drg|ir|hj?|prof|drs)$/i.test(w)) ?? words[0] ?? '';
}
