import { useForm } from '@inertiajs/react';
import { Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ResultData } from '../types';

/** Pesan Tim Verifikasi yang tampil bersama hasil di tautan pemohon tanpa akun. */
export function ResultMessageDialog({ result, onClose }: { result: ResultData; onClose: () => void }) {
    const form = useForm({ message: result.message ?? '' });
    return (
        <FormDialog onClose={onClose} title="Pesan untuk pemohon" submitLabel="Simpan pesan" processing={form.processing}
            onSubmit={() => form.put(`/hasil/${result.id}/pesan`, { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Pesan" error={form.errors.message} hint="Dibaca siapa pun yang memegang tautan. Jangan tulis kata sandi.">
                <Textarea rows={4} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} placeholder="Contoh: panduan teknis kami kirim lewat email hari ini." />
            </Field>
        </FormDialog>
    );
}
