import { Card } from '@/components/ui/card';
import { Field, FileInput, Input } from '@/components/ui/form';
import type { ApplyData, LetterData, SubmissionCard } from './types';

/** Langkah "Surat dan kontak" saat petugas mengajukan atas nama OPD dari surat resmi. */
export function LetterStep({ data, onChange, errors }: { data: LetterData; onChange: (patch: Partial<LetterData>) => void; errors: Record<string, string> }) {
    const text = (key: Exclude<keyof LetterData, 'file'>, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
        <Input value={data[key]} onChange={(e) => onChange({ [key]: e.target.value })} {...props} />
    );
    return (
        <>
            <Card className="grid gap-4 p-5 sm:grid-cols-2">
                <h3 className="font-semibold text-slate-900 sm:col-span-2">Surat resmi</h3>
                <Field label="Nomor surat" required error={errors['letter.number']}>{text('number')}</Field>
                <Field label="Tanggal surat" required error={errors['letter.date']}>{text('date', { type: 'date' })}</Field>
                <Field label="Pindaian surat" required className="sm:col-span-2" error={errors['letter.file']}>
                    <FileInput file={data.file} onFile={(f) => onChange({ file: f })} accept=".pdf,.jpg,.jpeg,.png" types="PDF atau foto" />
                </Field>
                <Field label="Penandatangan (opsional)" className="sm:col-span-2" error={errors['letter.signatory']}>{text('signatory')}</Field>
            </Card>
            <Card className="grid gap-4 p-5 sm:grid-cols-2">
                <div className="sm:col-span-2">
                    <h3 className="font-semibold text-slate-900">Kontak pemohon</h3>
                    <p className="text-sm text-slate-500">Orang yang dihubungi Tim Verifikasi. Isi email, nomor HP, atau keduanya.</p>
                </div>
                <Field label="Nama kontak" required className="sm:col-span-2" error={errors['letter.contact_name']}>{text('contact_name')}</Field>
                <Field label="Email" error={errors['letter.contact_email']}>{text('contact_email', { type: 'email' })}</Field>
                <Field label="Nomor HP" error={errors['letter.contact_phone']}>{text('contact_phone', { type: 'tel' })}</Field>
            </Card>
        </>
    );
}

/** Isi (atau lepas) isian baku "surat_permohonan" dengan pindaian surat, selama jenis berkasnya diterima isian itu. */
export function withLetterScan(cards: SubmissionCard[], files: ApplyData['files'], scan: File | null, previous: File | null, types: Record<string, string[]>): ApplyData['files'] {
    const out = { ...files };
    const ext = scan?.name.split('.').pop()?.toLowerCase() ?? '';
    cards.forEach((cd) => cd.components.forEach((c) => {
        if (c.type !== 'upload' || c.field !== 'surat_permohonan') return;
        const current = out[cd.id]?.[c.key];
        if (current && current !== previous) return; // petugas sudah memilih berkas lain
        const { [c.key]: _old, ...rest } = out[cd.id] ?? {};
        const accepted = scan && (!c.accept?.length || c.accept.some((k) => types[k]?.includes(ext)));
        out[cd.id] = accepted ? { ...rest, [c.key]: scan } : rest;
    }));
    return out;
}
