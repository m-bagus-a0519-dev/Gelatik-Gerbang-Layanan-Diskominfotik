import { Link, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Select } from '@/components/ui/form';
import { AuthLayout } from '@/layouts/AuthLayout';

/** Pendaftaran mandiri akun OPD (docs/18 §3); hanya bisa dibuka bila sakelarnya aktif. */
export default function Register({ opds }: { opds: { id: number; name: string }[] }) {
    const form = useForm({ name: '', opd_id: '', email: '', phone: '', nip: '', title: '', password: '', password_confirmation: '', consent: false });
    const text = (key: 'name' | 'email' | 'phone' | 'nip' | 'title' | 'password' | 'password_confirmation', props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
        <Input className="h-11" value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} {...props} />
    );
    return (
        <AuthLayout wide title="Daftar akun OPD" description={<>Sudah punya akun? <Link href="/login" className="font-semibold text-brand-700 hover:underline">Masuk</Link></>}
            aside={
                <div className="max-w-sm">
                    <p className="text-4xl font-extrabold leading-[1.12] tracking-[-0.02em]">Satu akun untuk semua <span className="text-gold-400">layanan Diskominfotik.</span></p>
                    <ol className="mt-7 list-decimal space-y-3 pl-5 text-[15px] text-brand-100">
                        <li>Isi data diri dan OPD Anda.</li>
                        <li>Buka tautan konfirmasi di email.</li>
                        <li>Langsung ajukan layanan.</li>
                    </ol>
                </div>
            }>
            <form className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post('/daftar', { preserveScroll: true, onError: () => form.reset('password', 'password_confirmation') }); }}>
                <Field label="Nama lengkap" required error={form.errors.name}>{text('name', { required: true, autoComplete: 'name' })}</Field>
                <Field label="Perangkat daerah (OPD)" required error={form.errors.opd_id}>
                    <Select className="h-11" required value={form.data.opd_id} onChange={(e) => form.setData('opd_id', e.target.value)}>
                        <option value="">Pilih OPD</option>
                        {opds.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                    </Select>
                </Field>
                <Field label="Email" required hint="Boleh email pribadi atau email dinas." error={form.errors.email}>{text('email', { type: 'email', required: true, autoComplete: 'email' })}</Field>
                <Field label="Nomor HP" required error={form.errors.phone}>{text('phone', { type: 'tel', required: true, autoComplete: 'tel' })}</Field>
                <Field label="NIP (opsional)" hint="Kosongkan bila bukan ASN." error={form.errors.nip}>{text('nip', { inputMode: 'numeric', placeholder: '18 angka' })}</Field>
                <Field label="Jabatan (opsional)" error={form.errors.title}>{text('title')}</Field>
                <Field label="Kata sandi" required hint="Minimal 8 karakter." error={form.errors.password}>{text('password', { type: 'password', required: true, autoComplete: 'new-password' })}</Field>
                <Field label="Ulangi kata sandi" required>{text('password_confirmation', { type: 'password', required: true, autoComplete: 'new-password' })}</Field>
                <div className="sm:col-span-2">
                    <Checkbox checked={form.data.consent} onChange={(v) => form.setData('consent', v)} label="Saya setuju data ini dipakai untuk memeriksa identitas dan menghubungi saya tentang permohonan layanan." />
                    {form.errors.consent && <p className="mt-1 text-xs font-medium text-rose-600">{form.errors.consent}</p>}
                </div>
                <Button type="submit" variant="accent" size="lg" className="sm:col-span-2" disabled={form.processing}>{form.processing ? 'Mendaftarkan…' : 'Daftar'}</Button>
            </form>
        </AuthLayout>
    );
}
