import { Link, useForm } from '@inertiajs/react';
import { Package as PackageIcon, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/form';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn, tc } from '@/lib/utils';

/** Daftar paket layanan tim (admin tim melihat paket timnya). */

interface Pkg { id: number; code: string; name: string; description?: string; is_active: boolean; items: number; cards: number; card_kinds: Record<string, number> }
interface T { id: number; name: string; full_name: string; code: string; color: string; can_manage: boolean; packages: Pkg[] }

export default function PackagesIndex({ teams }: { teams: T[] }) {
    const [open, setOpen] = useState(false);
    // Paket baru hanya untuk unit tempat pengguna boleh mengelola paket.
    const ownTeams = teams.filter((t) => t.can_manage);
    const form = useForm({ team_id: ownTeams[0]?.id ?? '', name: '' });
    return (
        <AppLayout title="Tugas tim" active="paket">
            <PageHeader title="Tugas tim" description="Tugas yang bisa dikerjakan tiap tim: data yang dibutuhkan, formulir untuk OPD, dan hasil kerja tim. Admin website memakainya untuk menyusun layanan."
                actions={ownTeams.length ? <Button onClick={() => setOpen(true)}><Plus /> Tugas tim baru</Button> : undefined} />
            <div className="space-y-8">
                {teams.map((t) => (
                    <section key={t.id}>
                        <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-800">
                            <span className={cn('size-2.5 rounded-full', tc(t.color).dot)} /> {t.full_name}
                        </h2>
                        {t.packages.length === 0 ? (
                            <div className="rounded-2xl bg-white ring-1 ring-slate-200"><EmptyState icon={<PackageIcon />} title="Belum ada tugas tim">Tambahkan tugas tim agar tim ini bisa dipakai di layanan dinas.</EmptyState></div>
                        ) : (
                            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                {t.packages.map((p) => (
                                    <Link key={p.id} href={`/paket/${p.id}`} className="group rounded-2xl bg-white p-4 ring-1 ring-slate-200 transition hover:ring-brand-300 hover:shadow-soft">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-semibold text-slate-900 group-hover:text-brand-900">{p.name}</p>
                                            {!p.is_active && <Badge>Nonaktif</Badge>}
                                        </div>
                                        {p.description && <p className="mt-1 line-clamp-2 text-sm text-slate-500">{p.description}</p>}
                                        <div className="mt-3 flex flex-wrap gap-1.5 text-xs">
                                            <span className="rounded-md bg-slate-100 px-2 py-0.5 text-slate-600">{p.items} item</span>
                                            <span className="rounded-md bg-slate-100 px-2 py-0.5 text-slate-600">{p.cards} formulir</span>
                                            {p.card_kinds.submission && <span className="rounded-md bg-brand-50 px-2 py-0.5 text-brand-700">saat pengajuan</span>}
                                            {p.card_kinds.manual && <span className="rounded-md bg-gold-50 px-2 py-0.5 text-gold-600">manual</span>}
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>
                ))}
            </div>
            <Dialog open={open} onOpenChange={setOpen} title="Tugas tim baru" footer={<><Button variant="ghost" onClick={() => setOpen(false)}>Batal</Button><Button disabled={!form.data.name || form.processing} onClick={() => form.post('/paket')}>Buat paket</Button></>}>
                <div className="space-y-4">
                    <Field label="Tim"><Select value={form.data.team_id} onChange={(e) => form.setData('team_id', Number(e.target.value))}>{ownTeams.map((t) => <option key={t.id} value={t.id}>{t.full_name}</option>)}</Select></Field>
                    <Field label="Nama tugas tim" required><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Pembuatan sertifikat SSL" /></Field>
                </div>
            </Dialog>
        </AppLayout>
    );
}
