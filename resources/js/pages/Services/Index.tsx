import { Link, router, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Plus, Siren } from 'lucide-react';
import { useState } from 'react';
import { Icon } from '@/components/icons';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClass } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field, Input } from '@/components/ui/form';
import { PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';

interface Svc {
    id: number; code: string; name: string; icon: string; category?: string; description?: string; is_active: boolean; requests_count: number;
    active_version?: number | null; phases: number; draft?: { id: number; number: number } | null; latest_id: number; allow_letter: boolean; bot_mode: string; emergency: boolean;
}

export default function ServicesIndex({ services }: { services: Svc[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', category: '' });
    return (
        <AppLayout title="Penyusun layanan" active="penyusun">
            <PageHeader
                title="Penyusun layanan dinas"
                description="Gambar alur layanan antar tim tanpa koding. Setiap perubahan dibuat sebagai draf; permohonan yang sedang berjalan tetap memakai versinya."
                actions={
                    <>
                        <Slot name="services.index.actions" />
                        <Button onClick={() => setOpen(true)}><Plus /> Layanan baru</Button>
                    </>
                }
            />
            <Card>
                <ul className="divide-y divide-slate-100">
                    {services.map((s) => (
                        <li key={s.id} className="flex flex-col gap-3 px-5 py-4 md:flex-row md:items-center">
                            <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', s.emergency ? 'bg-rose-50 text-rose-600' : 'bg-brand-50 text-brand-800')}><Icon name={s.icon} className="size-5" /></span>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold text-slate-900">{s.name}</span>
                                    {s.active_version ? <Badge tone="green">Terbit v{s.active_version}</Badge> : <Badge>Belum terbit</Badge>}
                                    {s.draft && <Badge tone="amber">Draf v{s.draft.number}</Badge>}
                                    {s.allow_letter && <Badge>Bisa lewat surat</Badge>}
                                    {s.bot_mode !== 'none' && <Badge>{s.bot_mode === 'full' ? 'Bisa lewat bot' : 'Bot: butuh akun'}</Badge>}
                                    {s.emergency && <Badge tone="red"><Siren className="size-3" /> Darurat</Badge>}
                                    {s.active_version && !s.is_active && <Badge>Disembunyikan</Badge>}
                                </div>
                                <p className="mt-0.5 truncate text-sm text-slate-500">{s.category ?? 'Tanpa kategori'} — {s.phases} bagian — {s.requests_count} permohonan</p>
                            </div>
                            <div className="flex gap-2">
                                {s.active_version && (
                                    <Button variant="ghost" size="sm" onClick={() => router.post(`/penyusun/${s.id}/tampilkan`, {}, { preserveScroll: true })}>
                                        {s.is_active ? <><EyeOff /> Sembunyikan</> : <><Eye /> Tampilkan</>}
                                    </Button>
                                )}
                                <Link href={`/penyusun/${s.id}/versi/${s.draft?.id ?? s.latest_id}`} className={buttonClass({ variant: s.draft ? 'primary' : 'secondary', size: 'sm' })}>
                                    {s.draft ? 'Lanjutkan draf' : 'Buka penyusun'}
                                </Link>
                            </div>
                        </li>
                    ))}
                </ul>
            </Card>

            <Dialog open={open} onOpenChange={setOpen} size="lg" title="Layanan dinas baru" description="Sesudah ini: pilih tim, gambar alurnya, lalu isi tiap kotak."
                footer={<><Button variant="ghost" onClick={() => setOpen(false)}>Batal</Button><Button disabled={!form.data.name || form.processing} onClick={() => form.post('/penyusun')}>Buat dan buka penyusun</Button></>}>
                <div className="space-y-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Nama layanan" required error={form.errors.name}><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Permohonan hosting aplikasi" /></Field>
                        <Field label="Kategori"><Input value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} placeholder="Infrastruktur" /></Field>
                    </div>
                </div>
            </Dialog>
        </AppLayout>
    );
}
