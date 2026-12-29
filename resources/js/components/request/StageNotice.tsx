import type { StageData } from './types';

/** Pemberitahuan di atas tombol tahap: berkas dikembalikan, menunggu tinjauan, atau sedang ditinjau ulang. */
export function StageNotice({ s }: { s: StageData }) {
    if (s.notice === 'berkas_dikembalikan')
        return <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Berkas permohonan ini dikembalikan ke OPD untuk diperbaiki. Lanjutkan bila pekerjaan Anda tidak terpengaruh, atau kembalikan bila berkas salah.</p>;
    if (s.notice === 'menunggu_tinjauan')
        return <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 ring-1 ring-slate-200">Menunggu data yang benar dari langkah sebelumnya.</p>;
    if (s.review)
        return <p className="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-900 ring-1 ring-rose-200"><b>{s.review.from}</b> mengembalikan: {s.review.note}</p>;
    return null;
}
