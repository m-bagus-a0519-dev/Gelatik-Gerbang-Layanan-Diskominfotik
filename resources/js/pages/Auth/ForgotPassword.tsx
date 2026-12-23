import { Link, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/form';
import { AuthLayout } from '@/layouts/AuthLayout';
import type { SharedProps } from '@/types';

/** Minta tautan kata sandi baru. Jawabannya sama untuk email terdaftar maupun tidak. */
export default function ForgotPassword() {
    const { app, flash } = usePage<SharedProps>().props;
    const form = useForm({ email: '' });
    return (
        <AuthLayout title="Lupa kata sandi" description="Tulis email akun Anda. Kami kirim tautan untuk membuat kata sandi baru.">
            {!app.mail_ready && (
                <p className="mb-4 rounded-2xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">Pengiriman email belum diatur. Hubungi admin portal untuk dibuatkan kata sandi baru.</p>
            )}
            {flash.success ? (
                <p role="status" className="rounded-2xl bg-brand-50 p-4 text-sm text-brand-800">{flash.success}</p>
            ) : (
                <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/sandi/lupa'); }}>
                    <Field label="Email" error={form.errors.email}><Input className="h-11" type="email" required autoComplete="username" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing}>Kirim tautan</Button>
                </form>
            )}
            <Link href="/login" className="mt-5 inline-block py-2 text-sm font-semibold text-brand-700 hover:underline">Kembali ke halaman masuk</Link>
        </AuthLayout>
    );
}
