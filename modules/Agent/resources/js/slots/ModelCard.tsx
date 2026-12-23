import { router, useForm } from '@inertiajs/react';
import { Save, Sparkles } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/form';

/** Superadmin: penyedia model untuk asisten portal. Kosong = asisten memakai pencarian biasa. */
export default function ModelCard({ settings }: { settings?: { url: string; model: string; has_key: boolean } }) {
    const form = useForm({ url: settings?.url ?? '', model: settings?.model ?? '', key: '' });
    const on = !!settings?.url;
    return (
        <Card className="mt-5">
            <CardHeader title="Model AI untuk asisten portal" description="Tanpa model, asisten tetap berguna sebagai pencarian. Dengan model, ia bisa menjawab pertanyaan bebas." action={<Badge tone={on ? 'green' : 'slate'}>{on ? 'Diatur' : 'Belum diatur'}</Badge>} />
            <CardBody>
                <form className="grid gap-4 md:grid-cols-3" onSubmit={(e) => { e.preventDefault(); form.put('/admin/asisten', { preserveScroll: true, onSuccess: () => { form.reset('key'); form.setDefaults(); } }); }}>
                    <Field label="Alamat API" error={form.errors.url} hint="Bentuk chat completions, tanpa /chat/completions di akhir."><Input value={form.data.url} placeholder="https://…/v1" onChange={(e) => form.setData('url', e.target.value)} /></Field>
                    <Field label="Nama model" error={form.errors.model}><Input value={form.data.model} onChange={(e) => form.setData('model', e.target.value)} /></Field>
                    <Field label="Kunci penyedia" error={form.errors.key}><Input type="password" autoComplete="new-password" value={form.data.key} placeholder={settings?.has_key ? 'Tersimpan. Isi untuk mengganti.' : ''} onChange={(e) => form.setData('key', e.target.value)} /></Field>
                    <p className="rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06] md:col-span-3">Pertanyaan pengguna, judul permohonan, nama OPD, nama pemohon, dan statusnya dikirim ke penyedia ini. Isi formulir, kontak, dan berkas tidak ikut.</p>
                    <div className="flex justify-end gap-2 md:col-span-3">
                        <Button variant="secondary" disabled={!on || form.isDirty} onClick={() => router.post('/admin/asisten/uji', {}, { preserveScroll: true })}><Sparkles /> Uji</Button>
                        <Button type="submit" disabled={form.processing}><Save /> Simpan</Button>
                    </div>
                </form>
            </CardBody>
        </Card>
    );
}
