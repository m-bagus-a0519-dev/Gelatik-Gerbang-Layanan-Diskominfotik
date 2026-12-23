import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Field, Input } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { SharedProps } from '@/types';

/**
 * Dialog kata sandi untuk aksi penting setelah lama tidak aktif (docs/14 §7). Muncul saat server menjawab "butuh_sandi";
 * isian di halaman tetap ada, jadi pengguna cukup menekan kirim sekali lagi.
 */
export function PasswordGate() {
    const errors = usePage<SharedProps>().props.errors as Record<string, string> | undefined;
    const [open, setOpen] = useState(false);
    const form = useForm({ password: '' });
    useEffect(() => { if (errors?.butuh_sandi) setOpen(true); }, [errors]);
    if (!open) return null;
    const close = () => { setOpen(false); form.reset(); };
    return (
        <FormDialog onClose={close} size="sm" title="Masukkan kata sandi" submitLabel="Lanjutkan" processing={form.processing}
            onSubmit={() => form.post('/akun/konfirmasi-sandi', { preserveScroll: true, preserveState: true, onSuccess: close })}>
            <p className="mb-4 text-sm text-slate-600">Anda lama tidak aktif di perangkat ini. Isian Anda tidak hilang.</p>
            <Field label="Kata sandi" error={form.errors.password}><Input type="password" autoFocus autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></Field>
        </FormDialog>
    );
}
