import { useForm } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { Field, FileInput, Input, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ResultData } from '../types';

/** Terbitkan ulang hasil resmi yang keliru: hasil baru menggantikan yang lama, alur tidak mundur, OPD diberi tahu. */
export function ReissueDialog({ result, onClose }: { result: ResultData; onClose: () => void }) {
    const form = useForm({ title: result.title, file: null as File | null, link: '', reason: '' });
    const errs = form.errors as Record<string, string>;
    return (
        <FormDialog onClose={onClose} title="Perbarui dokumen hasil" icon={<RefreshCw />} submitLabel="Perbarui dokumen" processing={form.processing}
            description="Hasil lama tetap tercatat dengan tanda diganti. Lampiran teknis dari tim pindah ke hasil baru."
            disabled={!form.data.reason.trim() || (!form.data.file && !form.data.link)}
            onSubmit={() => form.post(`/hasil/${result.id}/terbitkan-ulang`, { forceFormData: true, preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Judul" required error={errs.title}><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                <Field label="Berkas hasil (PDF)" error={errs.file}><FileInput file={form.data.file} onFile={(f) => form.setData('file', f)} accept=".pdf" types="PDF" /></Field>
                <Field label="atau tautan" error={errs.link}><Input type="url" placeholder="https://" value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} /></Field>
                <Field label="Alasan penerbitan ulang (dibaca OPD)" required error={errs.reason ?? errs.result}>
                    <Textarea rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="Contoh: nomor surat salah." />
                </Field>
            </div>
        </FormDialog>
    );
}
