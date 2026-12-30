import { Field, Textarea } from '@/components/ui/form';

/**
 * Kolom kiri editor tugas tim (docs/28 R0): dua tulisan biasa. Dibaca admin website saat menyusun formulir pengajuan dan
 * tim lain saat menyerahkan kiriman; sistem tidak mencocokkan isinya.
 */
export function RequestTextsPanel({ detail, requirements, onDetail, onRequirements, readOnly }: {
    detail: string; requirements: string; onDetail: (v: string) => void; onRequirements: (v: string) => void; readOnly: boolean;
}) {
    return (
        <fieldset disabled={readOnly} className="space-y-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
            <h3 className="text-sm font-semibold text-slate-800">Yang dibutuhkan tim <span className="text-xs font-normal text-slate-500">(opsional)</span></h3>
            <Field label="Detail permintaan" hint="Yang perlu Anda ketahui dari OPD. Admin website membacanya saat menyusun formulir pengajuan.">
                <Textarea rows={6} value={detail} placeholder="Mis. nama kegiatan, tanggal dan jam, jumlah peserta" onChange={(e) => onDetail(e.target.value)} />
            </Field>
            <Field label="Syarat" hint="Yang harus ada sebelum tugas dikerjakan, dari OPD atau tim sebelumnya. Bila diisi, tim sebelumnya wajib mengirim sesuatu saat selesai.">
                <Textarea rows={4} value={requirements} placeholder="Mis. laporan uji keamanan, SK jabatan" onChange={(e) => onRequirements(e.target.value)} />
            </Field>
        </fieldset>
    );
}
