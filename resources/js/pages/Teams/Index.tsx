import { useForm } from '@inertiajs/react';
import { KeyRound, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input, Select, Textarea } from '@/components/ui/form';
import { Avatar, PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn, tc, teamColor } from '@/lib/utils';

/** Daftar tim dan sub-tim beserta anggota, koordinator, dasar SK, paket, dan pengelola paket. */

interface Member { id: number; name: string; active: boolean; role: 'anggota' | 'koordinator'; is_package_manager: boolean }
interface T {
    id: number; code: string; name: string; kind: string; bidang?: string | null; color: string; description?: string; parent_id?: number | null;
    sk_number?: string | null; sk_date?: string | null; can_assign_managers: boolean;
    members: Member[]; packages: { id: number; name: string }[]; children?: T[];
}

const skDate = (d?: string | null) => (d ? new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${d}T00:00:00`)) : '');

export default function TeamsIndex({ teams, bidangs = [], canManage }: { teams: T[]; bidangs?: string[]; canManage: boolean }) {
    const [edit, setEdit] = useState<Partial<T> | null>(null);
    const [managers, setManagers] = useState<T | null>(null);
    const [bidangFilter, setBidangFilter] = useState('');
    const shown = bidangFilter ? teams.filter((t) => (t.bidang ?? '') === bidangFilter) : teams;
    return (
        <AppLayout title="Tim dan sub-tim" active="tim">
            <PageHeader title="Tim dan sub-tim" description="Susunan tim sesuai SK Tim Integrasi Layanan Digital. Sub-tim hanya satu tingkat dan mewarisi bidang induknya. Anggota dan koordinator diatur di akun masing-masing pegawai."
                actions={canManage && <Button onClick={() => setEdit({ color: 'sky' })}><Plus /> Tim baru</Button>} />
            {bidangs.length > 0 && (
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium text-slate-500">Bidang:</span>
                    <button type="button" onClick={() => setBidangFilter('')}
                        className={cn('rounded-full px-3 py-1 text-xs font-medium transition', !bidangFilter ? 'bg-brand-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50')}>
                        Semua bidang
                    </button>
                    {bidangs.map((b) => (
                        <button key={b} type="button" onClick={() => setBidangFilter(b)}
                            className={cn('rounded-full px-3 py-1 text-xs font-medium transition', bidangFilter === b ? 'bg-brand-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50')}>
                            {b}
                        </button>
                    ))}
                </div>
            )}
            <div className="space-y-4">
                {shown.map((t) => (
                    <Card key={t.id} className="overflow-hidden">
                        <TeamRow t={t} canManage={canManage} onEdit={() => setEdit(t)} onManagers={() => setManagers(t)} top />
                        {t.children && t.children.length > 0 && (
                            <div className="divide-y divide-slate-100 border-t border-slate-100 bg-slate-50/50">
                                {t.children.map((c) => <TeamRow key={c.id} t={c} canManage={canManage} onEdit={() => setEdit(c)} onManagers={() => setManagers(c)} />)}
                            </div>
                        )}
                    </Card>
                ))}
            </div>
            {edit && <TeamDialog team={edit} parents={teams} bidangs={bidangs} onClose={() => setEdit(null)} />}
            {managers && <ManagersDialog team={managers} onClose={() => setManagers(null)} />}
        </AppLayout>
    );
}

function TeamRow({ t, canManage, onEdit, onManagers, top }: { t: T; canManage: boolean; onEdit: () => void; onManagers: () => void; top?: boolean }) {
    const c = tc(t.color);
    const coordinators = t.members.filter((m) => m.role === 'koordinator');
    const workers = t.members.filter((m) => m.role === 'anggota');
    const managers = workers.filter((m) => m.is_package_manager);
    const hasChildren = !!t.children?.length;
    return (
        <div className={cn('flex flex-col gap-3 px-5 py-4 md:flex-row md:items-start', !top && 'pl-12')}>
            <span className={cn('mt-1.5 size-3 shrink-0 rounded-full', c.dot)} />
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className={cn('font-semibold text-slate-900', !top && 'text-[15px] font-medium')}>{t.name}</span>
                    <span className="text-xs font-medium tabular-nums text-slate-400">{t.code}</span>
                    {top && t.bidang && <Badge tone="slate">Bidang {t.bidang}</Badge>}
                    {t.kind === 'verifikasi' && <Badge tone="violet">Pintu depan</Badge>}
                </div>
                {t.description && <p className="mt-0.5 text-sm text-slate-500">{t.description}</p>}
                <dl className="mt-2 space-y-1 text-xs text-slate-600">
                    {coordinators.length > 0 && <div><dt className="inline text-slate-400">Koordinator: </dt><dd className="inline">{coordinators.map((m) => m.name).join(', ')}</dd></div>}
                    <div>
                        <dt className="inline text-slate-400">Anggota: </dt>
                        <dd className="inline">
                            {workers.length ? workers.map((m, i) => (
                                <span key={m.id} className={cn(!m.active && 'text-slate-400 line-through')}>
                                    {i > 0 && ', '}{m.name}{m.is_package_manager && <span className="text-brand-700"> (pengelola tugas tim)</span>}
                                </span>
                            )) : hasChildren ? 'di sub-tim' : <span className="font-medium text-rose-600">belum ada anggota; langkah ke tim ini tidak bisa dikerjakan</span>}
                            {/* UA-9: semua anggota nonaktif sama artinya dengan tanpa anggota. */}
                            {workers.length > 0 && !workers.some((m) => m.active) && <span className="ml-1 font-medium text-rose-600">— semua anggota nonaktif; langkah ke tim ini tidak bisa dikerjakan</span>}
                        </dd>
                    </div>
                    <div><dt className="inline text-slate-400">Tugas tim: </dt><dd className="inline">{t.packages.length ? t.packages.map((p) => p.name).join(', ') : hasChildren ? 'dikelola sub-tim' : 'belum ada'}{t.packages.length > 0 && !managers.length && workers.length > 0 ? ' — dikelola semua anggota' : ''}</dd></div>
                    {(t.sk_number || t.sk_date) && <div><dt className="inline text-slate-400">Dasar: </dt><dd className="inline">SK {t.sk_number}{t.sk_date ? `, ${skDate(t.sk_date)}` : ''}</dd></div>}
                </dl>
            </div>
            <div className="flex shrink-0 items-center gap-1">
                {t.can_assign_managers && workers.length > 0 && t.packages.length > 0 && (
                    <Button variant="ghost" size="sm" onClick={onManagers}><KeyRound /> Pengelola tugas tim</Button>
                )}
                {canManage && <Button variant="ghost" size="icon" onClick={onEdit} aria-label="Ubah tim"><Pencil /></Button>}
            </div>
        </div>
    );
}

/** Koordinator menunjuk anggota yang boleh mengubah paket unit ini; kosong = semua anggota setara. */
function ManagersDialog({ team, onClose }: { team: T; onClose: () => void }) {
    const workers = team.members.filter((m) => m.role === 'anggota');
    const form = useForm({ user_ids: workers.filter((m) => m.is_package_manager).map((m) => m.id) });
    const toggle = (id: number) => form.setData('user_ids', form.data.user_ids.includes(id) ? form.data.user_ids.filter((x) => x !== id) : [...form.data.user_ids, id]);
    return (
        <Dialog open onOpenChange={onClose} title={`Pengelola tugas tim ${team.name}`}
            description="Bawaan: semua anggota setara mengelola tugas tim unit ini. Bila Anda menunjuk pengelola, hanya mereka yang bisa mengubah formulir, pilihan, dan template."
            footer={<><Button variant="ghost" onClick={onClose}>Batal</Button><Button onClick={() => form.put(`/tim/${team.id}/pengelola-paket`, { onSuccess: onClose, preserveScroll: true })} disabled={form.processing}>Simpan</Button></>}>
            <div className="space-y-2">
                {workers.map((m) => <Checkbox key={m.id} checked={form.data.user_ids.includes(m.id)} onChange={() => toggle(m.id)} label={m.name} />)}
                <p className="pt-2 text-xs text-slate-500">{form.data.user_ids.length ? `${form.data.user_ids.length} pengelola dipilih.` : 'Tidak ada yang dipilih: semua anggota boleh mengelola tugas tim.'}</p>
            </div>
        </Dialog>
    );
}

function TeamDialog({ team, parents, bidangs, onClose }: { team: Partial<T>; parents: T[]; bidangs: string[]; onClose: () => void }) {
    const form = useForm({ code: team.code ?? '', name: team.name ?? '', bidang: team.parent_id ? '' : (team.bidang ?? ''), description: team.description ?? '', color: team.color ?? 'sky', parent_id: team.parent_id ?? '', sk_number: team.sk_number ?? '', sk_date: team.sk_date ?? '' });
    const submit = () => (team.id ? form.put(`/tim/${team.id}`, { onSuccess: onClose }) : form.post('/tim', { onSuccess: onClose }));
    const isSub = !!form.data.parent_id;
    // Lingkup pengawas bisa mengikuti bidang, jadi perubahan bidang (atau induk) menggeser siapa yang mengawasi (docs/19 §4).
    const bidangChanged = !!team.id && (String(form.data.parent_id || '') !== String(team.parent_id ?? '') || (!isSub && form.data.bidang.trim() !== (team.bidang ?? '')));
    const parentBidang = isSub ? parents.find((p) => String(p.id) === String(form.data.parent_id))?.bidang : null;
    return (
        <Dialog open onOpenChange={onClose} title={team.id ? 'Ubah tim' : 'Tim baru'}
            footer={<><Button variant="ghost" onClick={onClose}>Batal</Button><Button onClick={submit} disabled={form.processing}>Simpan</Button></>}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Kode" required error={form.errors.code}><Input value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} placeholder="INFRA-DEP" /></Field>
                <Field label="Induk (untuk sub-tim)">
                    <Select value={form.data.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)}>
                        <option value="">Tim utama</option>
                        {parents.filter((p) => p.id !== team.id).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                    </Select>
                </Field>
                <Field label="Nama" required className="sm:col-span-2" error={form.errors.name}><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field label="Bidang" className="sm:col-span-2" hint={isSub ? `Sub-tim mewarisi bidang induknya${parentBidang ? ` (${parentBidang})` : ''}.` : 'Mis. TIK, SPBE, Persandian, Statistik.'} error={form.errors.bidang}>
                    <Input value={isSub ? (parentBidang ?? '') : form.data.bidang} disabled={isSub} list="daftar-bidang"
                        onChange={(e) => form.setData('bidang', e.target.value)} placeholder="Mis. TIK" />
                    <datalist id="daftar-bidang">{bidangs.map((b) => <option key={b} value={b} />)}</datalist>
                </Field>
                {bidangChanged && <p className="rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06] sm:col-span-2"><b className="font-semibold">Pengawas tim ini akan ikut berubah</b> bila lingkupnya diatur menurut bidang.</p>}
                <Field label="Deskripsi" className="sm:col-span-2"><Textarea value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                <Field label="Nomor SK" hint="Dasar susunan anggota tim." error={form.errors.sk_number}><Input value={form.data.sk_number} onChange={(e) => form.setData('sk_number', e.target.value)} placeholder="Mis. 800/123/V.25/2026" /></Field>
                <Field label="Tanggal SK" error={form.errors.sk_date}><Input type="date" value={form.data.sk_date} onChange={(e) => form.setData('sk_date', e.target.value)} /></Field>
                <div className="sm:col-span-2">
                    <p className="mb-1.5 text-sm font-medium text-slate-700">Warna</p>
                    <div className="flex gap-2">
                        {Object.keys(teamColor).map((c) => (
                            <button key={c} type="button" onClick={() => form.setData('color', c)} className={cn('size-8 rounded-full ring-offset-2', teamColor[c].dot, form.data.color === c && 'ring-2 ring-brand-700')} aria-label={c} />
                        ))}
                    </div>
                </div>
            </div>
        </Dialog>
    );
}
