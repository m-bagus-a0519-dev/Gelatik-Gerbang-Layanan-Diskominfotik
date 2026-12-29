import { useForm } from '@inertiajs/react';
import { Field, FileInput, Input, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { OutputLink } from '../StageHandover';
import type { ActionOf, StageData } from '../types';

/**
 * Dialog konsolidasi: Tim Verifikasi mengirim hasil resmi dan menutup fase. Lampiran resmi dari tim ikut sendiri, jadi
 * berkas atau tautan tambahan hanya wajib bila belum ada lampiran.
 */
export function ConsolidateDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'consolidate'>; onClose: () => void }) {
    const form = useForm<{ title: string; file: File | null; link: string; note: string }>({ title: action.result_label, file: null, link: '', note: '' });
    const attached = action.attachments.length > 0;
    return (
        <FormDialog onClose={onClose} title="Susun dan kirim hasil akhir"
            description={action.is_last ? 'Permohonan selesai setelah hasil ini dikirim.' : `Setelah ini bagian "${action.next}" dimulai.`}
            submitLabel="Kirim hasil akhir" processing={form.processing} disabled={!attached && !form.data.file && !form.data.link}
            onSubmit={() => form.post(`/tahap/${stage.id}/consolidate`, { forceFormData: true, preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Judul hasil" required error={form.errors.title}><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                {attached && (
                    <div className="rounded-lg bg-emerald-50 px-3 py-2.5 ring-1 ring-emerald-200">
                        <p className="text-sm font-semibold text-slate-900">Dari tim, ikut terkirim ke OPD</p>
                        <ul className="mt-1 space-y-1">{action.attachments.map((o) => <li key={o.id}><OutputLink o={o} /></li>)}</ul>
                        <p className="mt-1.5 text-xs text-slate-600">Tidak perlu diunggah ulang. Isi berkas atau tautan di bawah hanya bila Anda menambah dokumen lain.</p>
                    </div>
                )}
                <Field label={attached ? 'Dokumen tambahan (PDF, opsional)' : 'Berkas hasil (PDF)'} error={form.errors.file} hint="Dokumen resmi yang sudah ditandatangani. Tanda tangan elektronik menyusul lewat sakelar TTE.">
                    <FileInput onFile={(f) => form.setData('file', f)} accept=".pdf" types="PDF" />
                </Field>
                <Field label={attached ? 'Tautan tambahan (opsional)' : 'atau tautan'} error={form.errors.link}><Input value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} placeholder="https://" /></Field>
                <Field label="Pesan untuk pemohon (opsional)" hint="Tampil bersama hasil, juga di tautan status. Jangan tulis kata sandi."><Textarea value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            </div>
        </FormDialog>
    );
}
