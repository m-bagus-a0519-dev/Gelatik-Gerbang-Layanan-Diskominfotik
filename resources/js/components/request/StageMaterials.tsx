import { StageHandover } from './StageHandover';
import { StageInputs } from './StageInputs';
import type { StageData } from './types';

/**
 * Bahan kerja di panel "Tindakan Anda": catatan langkah sebelumnya, syarat tim, isian OPD, dan kiriman tim lain. Ditaruh di atas
 * tombol dan langsung terbuka, agar tim membacanya sebelum mulai bekerja.
 */
export function StageMaterials({ s }: { s: StageData }) {
    const notes = s.notes ?? [];
    return (
        <>
            {notes.length > 0 && (
                <div className="space-y-1 rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                    <p className="text-xs font-semibold text-slate-700">Catatan dari langkah sebelumnya</p>
                    {notes.map((n) => (
                        <p key={n.from} className="text-sm break-words whitespace-pre-line text-slate-700"><span className="font-medium">{n.from} ({n.team}):</span> {n.note}</p>
                    ))}
                </div>
            )}
            {s.texts?.requirements && (
                <div className="space-y-1 rounded-lg bg-amber-50 px-3 py-2 ring-1 ring-amber-200">
                    <p className="text-xs font-semibold text-amber-900">Syarat tim Anda</p>
                    <p className="text-sm break-words whitespace-pre-line text-slate-800">{s.texts.requirements}</p>
                    <p className="text-xs text-slate-600">Periksa bahan di bawah. Bila belum sesuai, tekan Kembalikan.</p>
                </div>
            )}
            {!!s.inputs?.length && <StageInputs inputs={s.inputs} open className="" />}
            <StageHandover s={s} className="" />
        </>
    );
}
