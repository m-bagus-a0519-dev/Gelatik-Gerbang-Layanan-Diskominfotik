import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useEffect, useMemo } from 'react';
import { Logo } from '@/components/Brand';
import { Tapis } from '@/components/Tapis';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Checkbox, Field, FileInput, Input } from '@/components/ui/form';
import { PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import type { Brand } from '@/types';

/**
 * Identitas portal (superadmin): nama, subjudul, nama instansi, dan logo, dengan pratinjau langsung.
 * Kolom yang dikosongkan kembali ke nilai bawaan dari config/portal.php.
 */

interface Props {
    brand: Brand;
    defaults: { name: string; subtitle: string; institution: string; contact: string; ticket_prefix: string };
    ticketPrefix: string;
    logoRules: { max_kb: number; mimes: string[] };
}

export default function BrandingPage({ brand, defaults, ticketPrefix, logoRules }: Props) {
    const form = useForm<{ name: string; subtitle: string; institution: string; contact: string; ticket_prefix: string; logo: File | null; remove_logo: boolean }>({
        name: brand.name, subtitle: brand.subtitle, institution: brand.institution, contact: brand.contact ?? '', ticket_prefix: ticketPrefix, logo: null, remove_logo: false,
    });
    const fileUrl = useMemo(() => (form.data.logo ? URL.createObjectURL(form.data.logo) : null), [form.data.logo]);
    useEffect(() => () => { if (fileUrl) URL.revokeObjectURL(fileUrl); }, [fileUrl]);

    const preview: Brand = {
        name: form.data.name.trim() || defaults.name,
        subtitle: form.data.subtitle.trim() || defaults.subtitle,
        institution: form.data.institution.trim() || defaults.institution,
        contact: form.data.contact.trim(),
        logo: fileUrl ?? (form.data.remove_logo ? null : brand.logo),
    };
    const save = () => form.post('/admin/identitas', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset('logo', 'remove_logo') });
    const accept = logoRules.mimes.map((m) => `.${m}`).join(',');

    return (
        <AppLayout title="Identitas portal" active="identitas">
            <PageHeader title="Identitas portal" description="Nama dan logo yang tampil di sidebar, halaman masuk, judul tab peramban, dan kaki halaman OPD."
                actions={<Button onClick={save} disabled={form.processing || !form.isDirty}><Save /> Simpan</Button>} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
                <Card>
                    <CardBody className="space-y-5 pt-5">
                        <Field label="Nama portal" hint={`Kosongkan untuk memakai bawaan: ${defaults.name}`} error={form.errors.name}>
                            <Input value={form.data.name} maxLength={40} onChange={(e) => form.setData('name', e.target.value)} />
                        </Field>
                        <Field label="Subjudul" hint="Tampil kecil di bawah nama, mis. nama instansi singkat." error={form.errors.subtitle}>
                            <Input value={form.data.subtitle} maxLength={60} onChange={(e) => form.setData('subtitle', e.target.value)} />
                        </Field>
                        <Field label="Nama instansi lengkap" hint="Dipakai di kaki halaman OPD." error={form.errors.institution}>
                            <Input value={form.data.institution} maxLength={150} onChange={(e) => form.setData('institution', e.target.value)} />
                        </Field>
                        <Field label="Kontak bantuan" hint="Tampil di kaki halaman depan, mis. nomor telepon atau email helpdesk." error={form.errors.contact}>
                            <Input value={form.data.contact} maxLength={200} onChange={(e) => form.setData('contact', e.target.value)} />
                        </Field>
                        <Field label="Awalan nomor tiket" hint={`Contoh: ${form.data.ticket_prefix || defaults.ticket_prefix}-2612-0001. Berlaku untuk tiket baru; tiket lama tidak berubah.`} error={form.errors.ticket_prefix}>
                            <Input value={form.data.ticket_prefix} maxLength={15} onChange={(e) => form.setData('ticket_prefix', e.target.value.toUpperCase())} />
                        </Field>
                        <Field label="Logo" error={form.errors.logo}
                            hint={`${logoRules.mimes.join(', ').toUpperCase()}, maks. ${Math.round(logoRules.max_kb / 1024)} MB, persegi 32–2000 piksel. SVG tidak diterima demi keamanan.`}>
                            <FileInput key={brand.logo ?? 'bawaan'} types="PNG, JPG, WEBP" maxKb={logoRules.max_kb} accept={accept} onFile={(f) => form.setData((d) => ({ ...d, logo: f, remove_logo: false }))} />
                        </Field>
                        {brand.logo && !form.data.logo && (
                            <Checkbox label="Kembalikan ke logo bawaan" checked={form.data.remove_logo} onChange={(v) => form.setData('remove_logo', v)} />
                        )}
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title="Pratinjau" description="Belum tersimpan sampai Anda menekan Simpan." />
                    <div className="space-y-3 px-5 pb-5">
                        <div className="relative overflow-hidden rounded-xl bg-brand-950 p-5">
                            <Tapis className="absolute inset-0 text-gold-300" opacity={0.18} />
                            <Logo light brand={preview} className="relative" />
                        </div>
                        <div className="rounded-xl bg-white p-5 ring-1 ring-slate-200"><Logo brand={preview} /></div>
                        <p className="text-xs text-slate-500">Judul tab: Beranda — {preview.name}</p>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
