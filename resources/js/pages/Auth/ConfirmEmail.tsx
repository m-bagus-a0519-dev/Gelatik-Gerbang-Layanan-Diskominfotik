import { router } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { AuthLayout } from '@/layouts/AuthLayout';

/** Satu-satunya halaman bagi pendaftar yang belum mengonfirmasi email. */
export default function ConfirmEmail({ email }: { email: string }) {
    const [busy, setBusy] = useState(false);
    const resend = () => router.post('/konfirmasi-email/kirim', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <AuthLayout title="Periksa email Anda" description={<>Kami mengirim tautan konfirmasi ke <b className="break-all font-semibold text-ink">{email}</b>.</>}>
            <div className="flex gap-3 rounded-2xl bg-brand-50 p-4 text-sm text-brand-800">
                <MailCheck className="size-5 shrink-0" />
                <p>Buka tautan itu untuk mengaktifkan akun, lalu Anda bisa mengajukan layanan. Bila belum masuk, periksa folder spam.</p>
            </div>
            <div className="mt-5 flex flex-wrap gap-2">
                <Button size="lg" onClick={resend} disabled={busy}>{busy ? 'Mengirim…' : 'Kirim ulang'}</Button>
                <Button size="lg" variant="ghost" onClick={() => router.post('/logout')}>Keluar</Button>
            </div>
            <p className="mt-5 text-sm text-muted">Salah menulis email? Keluar, lalu daftar lagi dengan email yang benar.</p>
        </AuthLayout>
    );
}
