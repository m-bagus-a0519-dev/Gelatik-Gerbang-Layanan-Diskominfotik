import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/form';
import { AuthLayout } from '@/layouts/AuthLayout';

/** Membuat kata sandi baru dari tautan email. */
export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });
    return (
        <AuthLayout title="Buat kata sandi baru" description={email}>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/sandi/baru', { onError: () => form.reset('password', 'password_confirmation') }); }}>
                <input type="email" value={email} autoComplete="username" readOnly hidden />
                <Field label="Kata sandi baru" hint="Minimal 8 karakter." error={form.errors.password ?? form.errors.email}>
                    <Input className="h-11" type="password" required autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                </Field>
                <Field label="Ulangi kata sandi baru">
                    <Input className="h-11" type="password" required autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                </Field>
                <Button type="submit" size="lg" className="w-full" disabled={form.processing}>Simpan kata sandi</Button>
            </form>
        </AuthLayout>
    );
}
