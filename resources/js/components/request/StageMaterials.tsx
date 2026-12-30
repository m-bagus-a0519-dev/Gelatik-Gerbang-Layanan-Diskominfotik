import { ComponentValue } from '@/components/CardFields';
import { StageHandover } from './StageHandover';
import { StageInputs } from './StageInputs';
import type { StageData } from './types';

/**
 * Bahan kerja di panel "Tindakan Anda": catatan langkah sebelumnya, syarat tim, isian OPD, dan kiriman tim lain. Ditaruh di atas
 * tombol dan langsung terbuka, agar tim membacanya sebelum mulai bekerja.
 */
export function StageMaterials({ s }: { s: StageData }) {
    const notes = s.notes ?? [];
    // Tim Verifikasi: yang dicentang admin tampil lebih dulu sebagai daftar cek; sisanya dilipat (docs/28 B4).
    const checks = s.type === 'verification' ? (s.inputs ?? []).flatMap((g) => g.components.filter((c) => c.verify)) : [];
    const inputs = checks.length ? (s.inputs ?? []).map((g) => ({ ...g, components: g.components.filter((c) => !c.verify) })).filter((g) => g.components.length) : (s.inputs ?? []);
    return (
        <>
            {notes.length > 0 && (
                <div className="space-y-1 rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                    <p className="text-xs font-semibold text-slate-700">Catatan dari langkah sebelumnya</p>
                    {notes.map((n) => (
                        <p key={n.key} className="text-sm break-words whitespace-pre-line text-slate-700"><span className="font-medium">{n.from} ({n.team}):</span> {n.note}</p>
                    ))}
                </div>
            )}
            {!!s.unchosen?.length && (
                <div className="space-y-1 rounded-lg bg-sky-50 px-3 py-2 ring-1 ring-sky-200">
                    <p className="text-sm font-semibold text-sky-900">OPD tidak memilih: {s.unchosen.join(', ')}</p>
                    <p className="text-xs text-slate-600">Bila langkah ini memang tidak diperlukan, tekan Selesai dan tulis "Tidak diperlukan" di catatan.</p>
                </div>
            )}
            {s.texts?.requirements && (
                <div className="space-y-1 rounded-lg bg-amber-50 px-3 py-2 ring-1 ring-amber-200">
                    <p className="text-xs font-semibold text-amber-900">Syarat tim Anda</p>
                    <p className="text-sm break-words whitespace-pre-line text-slate-800">{s.texts.requirements}</p>
                    <p className="text-xs text-slate-600">Periksa bahan di bawah. Bila belum sesuai, tekan Kembalikan.</p>
                </div>
            )}
            {checks.length > 0 && (
                <div className="space-y-2 rounded-lg bg-amber-50 px-3 py-2 ring-1 ring-amber-200">
                    <p className="text-xs font-semibold text-amber-900">Yang perlu dicek ({checks.length})</p>
                    <dl className="space-y-2 rounded-lg bg-white p-3 ring-1 ring-amber-100">{checks.map((c, n) => <ComponentValue key={`${c.key}${n}`} c={c} />)}</dl>
                </div>
            )}
            {inputs.length > 0 && <StageInputs inputs={inputs} open={!checks.length || inputs.some((g) => g.card.startsWith('Perbaikan'))} className="" />}
            <StageHandover s={s} className="" />
        </>
    );
}
