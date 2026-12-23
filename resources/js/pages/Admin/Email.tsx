import { router, useForm, usePage } from '@inertiajs/react';
import { Save, Send } from 'lucide-react';
import { useState } from 'react';
import { NotificationSettings, type PushState } from '@/components/admin/NotificationSettings';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input, Select } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { PageHeader } from '@/components/ui/misc';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout';
import { formatDateTime } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Settings { host: string; port: string; encryption: string; username: string; from_address: string; from_name: string; has_password: boolean; tested_at: string | null }
interface Props { settings: Settings; configured: boolean; encryptions: Record<string, string>; registration: { id: number; status: string } | null; push: PushState }

/** Superadmin: server email keluar dan sakelar pendaftaran mandiri dalam satu halaman (docs/18 §3). */
export default function EmailPage({ settings, configured, encryptions, registration, push }: Props) {
    const form = useForm({ host: settings.host, port: settings.port, encryption: settings.encryption, username: settings.username, password: '', from_address: settings.from_address, from_name: settings.from_name });
    const [testing, setTesting] = useState(false);
    const open = registration?.status === 'active';
    const text = (key: keyof typeof form.data, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => <Input value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} {...props} />;
    const toggle = (on: boolean) => registration && router.put(`/admin/sakelar/${registration.id}`, { status: on ? 'active' : 'inactive' }, { preserveScroll: true });
    return (
        <AppLayout title="Email dan notifikasi" active="email">
            <PageHeader title="Email dan notifikasi" description="Server email dipakai untuk konfirmasi pendaftar, lupa kata sandi, dan email cadangan." />
            <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <Card>
                    <CardHeader title="Server pengirim" description="Minta datanya ke pengelola email dinas."
                        action={settings.tested_at ? <Badge tone="green" dot>Teruji {formatDateTime(settings.tested_at)}</Badge> : <Badge tone="amber">Belum teruji</Badge>} />
                    <CardBody>
                        <form className="grid gap-4 sm:grid-cols-6" onSubmit={(e) => { e.preventDefault(); form.put('/admin/email', { preserveScroll: true, onSuccess: () => { form.reset('password'); form.setDefaults(); } }); }}>
                            <Field label="Server" required className="sm:col-span-3" error={form.errors.host}>{text('host', { placeholder: 'smtp.contoh.go.id' })}</Field>
                            <Field label="Port" required error={form.errors.port}>{text('port', { inputMode: 'numeric' })}</Field>
                            <Field label="Enkripsi" className="sm:col-span-2" error={form.errors.encryption}>
                                <Select value={form.data.encryption} onChange={(e) => form.setData('encryption', e.target.value)}>
                                    {Object.entries(encryptions).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                                </Select>
                            </Field>
                            <Field label="Nama pengguna" className="sm:col-span-3" error={form.errors.username}>{text('username', { autoComplete: 'off' })}</Field>
                            <Field label="Kata sandi" className="sm:col-span-3" error={form.errors.password}>{text('password', { type: 'password', autoComplete: 'new-password', placeholder: settings.has_password ? 'Tersimpan. Isi untuk mengganti.' : '' })}</Field>
                            <Field label="Alamat pengirim" required className="sm:col-span-3" error={form.errors.from_address}>{text('from_address', { type: 'email', placeholder: 'layanan@contoh.go.id' })}</Field>
                            <Field label="Nama pengirim" className="sm:col-span-3" hint="Kosong = nama portal." error={form.errors.from_name}>{text('from_name')}</Field>
                            <div className="flex justify-end gap-2 sm:col-span-6">
                                <Button variant="secondary" disabled={!configured || form.isDirty} title={form.isDirty ? 'Simpan perubahan dulu' : undefined} onClick={() => setTesting(true)}><Send /> Kirim email uji</Button>
                                <Button type="submit" disabled={form.processing}><Save /> Simpan</Button>
                            </div>
                        </form>
                    </CardBody>
                </Card>
                <div className="space-y-4">
                    <NotificationSettings push={push} mailReady={configured} />
                    {registration && (
                        <Card>
                            <CardHeader title="Pendaftaran mandiri" description="Pengguna OPD bisa mendaftar dari halaman masuk." action={<Switch checked={open} onCheckedChange={toggle} label="Pendaftaran mandiri" />} />
                            <CardBody>
                                <p className="text-sm text-slate-600">{open ? 'Sedang dibuka.' : 'Sedang ditutup. Akun yang sudah ada tetap bisa masuk, dan admin website tetap bisa membuatkan akun OPD.'}</p>
                            </CardBody>
                        </Card>
                    )}
                    {!settings.tested_at && (
                        <p className="rounded-2xl border border-amber-200 bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">
                            <b className="font-semibold">Email uji belum pernah berhasil.</b> {open ? 'Pendaftar mungkin tidak menerima tautan konfirmasi.' : 'Bila pendaftaran dibuka sekarang, pendaftar mungkin tidak menerima tautan konfirmasi.'}
                        </p>
                    )}
                </div>
            </div>
            {testing && <TestDialog onClose={() => setTesting(false)} />}
        </AppLayout>
    );
}

function TestDialog({ onClose }: { onClose: () => void }) {
    const form = useForm({ to: usePage<SharedProps>().props.auth!.user.email });
    return (
        <FormDialog onClose={onClose} size="sm" title="Kirim email uji" submitLabel="Kirim" processing={form.processing} onSubmit={() => form.post('/admin/email/uji', { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Kirim ke" error={form.errors.to}><Input type="email" value={form.data.to} onChange={(e) => form.setData('to', e.target.value)} /></Field>
        </FormDialog>
    );
}
