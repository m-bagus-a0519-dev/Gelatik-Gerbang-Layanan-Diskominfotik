import { router } from '@inertiajs/react';
import { KeyRound, LogOut, Pencil, Plus, Trash2, UserCog } from 'lucide-react';
import { useState } from 'react';
import type { Account, AccountOptions, CapabilityOption } from '@/components/admin/account-types';
import { AccountDialog } from '@/components/admin/AccountDialog';
import { CapabilityDialog } from '@/components/admin/CapabilityDialog';
import { CredentialDialog } from '@/components/admin/CredentialDialog';
import { OpdActions } from '@/components/admin/OpdActions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DataTable, type Column } from '@/components/ui/data-table';
import { Select } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { Avatar, EmptyState, PageHeader, Tabs } from '@/components/ui/misc';
import { Pagination } from '@/components/ui/pagination';
import { SearchInput } from '@/components/ui/search-input';
import AppLayout from '@/layouts/AppLayout';
import type { Paginated } from '@/types';

interface Props extends AccountOptions {
    users: Paginated<Account>;
    filters: { q?: string; role?: string; team?: string; tab?: string };
    counts: { pending: number; admin: number };
    onlyOpd: boolean;
    inheritable: CapabilityOption[];
}

/** Kelola akun (docs/19): superadmin semua jenis; admin website akun OPD; pemegang warisan juga pegawai dan pimpinan. */
export default function Users({ users, filters, counts, onlyOpd, inheritable, ...options }: Props) {
    const [edit, setEdit] = useState<Partial<Account> | null>(null);
    const [grant, setGrant] = useState<Account | null>(null);
    const [signOut, setSignOut] = useState<Account | null>(null);
    const [confirmSpam, setConfirmSpam] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const pending = filters.tab === 'menunggu';
    const pick = (id: number) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    const go = (p: Record<string, string | undefined>) => router.get('/admin/pengguna', { ...filters, ...p, page: undefined }, { preserveState: true, replace: true });
    const title = onlyOpd ? 'Akun OPD' : 'Akun pengguna';

    const markSpam = () => {
        router.post('/admin/akun-opd/spam', { ids: picked }, { preserveScroll: true, onFinish: () => { setPicked([]); setConfirmSpam(false); } });
    };

    const columns: Column<Account>[] = [
        ...(pending ? [{ key: 'pick', header: '', className: 'w-10 pr-0', render: (u: Account) => <input type="checkbox" aria-label={`Pilih ${u.name}`} checked={picked.includes(u.id)} onChange={() => pick(u.id)} className="size-4 accent-brand-800" /> }] : []),
        { key: 'name', header: 'Nama', render: (u) => <div className="flex items-center gap-3"><Avatar name={u.name} /><div><p className="font-medium text-slate-900">{u.name}</p><p className="text-xs text-slate-500">{u.email}</p>{(u.phone || u.nip) && <p className="text-xs text-slate-500">{[u.phone, u.nip && `NIP ${u.nip}`].filter(Boolean).join(' · ')}{u.nip_duplicate && <span className="font-medium text-amber-700"> (NIP dipakai akun lain)</span>}</p>}</div></div> },
        ...(onlyOpd ? [] : [{ key: 'role', header: 'Jenis akun', render: (u: Account) => <Badge tone={u.role === 'superadmin' ? 'gold' : u.role === 'opd' ? 'slate' : 'brand'}>{u.role_label}</Badge> }]),
        {
            key: 'unit', header: onlyOpd ? 'OPD' : 'OPD, keanggotaan, atau pengawasan', className: 'max-w-md whitespace-normal text-slate-600',
            render: (u) => (
                <div>
                    <div>{u.unit ?? u.title ?? '—'}</div>
                    {u.supervision_label && <div className="mt-1"><Badge tone="amber">Awasi: {u.supervision_label}</Badge></div>}
                    {!!u.capabilities?.length && <div className="mt-1"><Badge tone="gold">{u.capabilities.length} kewenangan tambahan</Badge></div>}
                </div>
            ),
        },
        {
            key: 'status', header: onlyOpd ? 'Akses' : 'Status',
            render: (u) => !u.is_active ? <Badge>Nonaktif</Badge> : u.level ? <Badge tone={u.level.tone}>{u.level.label}</Badge> : <Badge tone="green" dot>Aktif</Badge>,
        },
        ...(onlyOpd ? [{ key: 'requests', header: 'Permohonan', className: 'tabular-nums', render: (u: Account) => u.requests ?? 0 }] : []),
        {
            key: 'edit', header: '', className: 'text-right whitespace-nowrap',
            render: (u) => (
                <>
                    <OpdActions account={u} />
                    {inheritable.length > 0 && u.role === 'admin_web' && u.is_active && <Button variant="ghost" size="sm" onClick={() => setGrant(u)}><KeyRound /> Kewenangan</Button>}
                    {u.is_active && <Button variant="ghost" size="icon" onClick={() => setSignOut(u)} aria-label={`Keluarkan ${u.name} dari semua perangkat`} title="Keluarkan dari semua perangkat"><LogOut /></Button>}
                    <Button variant="ghost" size="icon" onClick={() => setEdit(u)} aria-label={`Ubah akun ${u.name}`}><Pencil /></Button>
                </>
            ),
        },
    ];

    return (
        <AppLayout title={title} active="pengguna">
            <PageHeader title={title}
                description={onlyOpd
                    ? 'Satu akun untuk satu orang. Akun pegawai dan admin dikelola superadmin.'
                    : 'Satu akun untuk satu orang. Pegawai dinas bisa menjadi anggota beberapa tim dan koordinator tim lain.'}
                actions={<Button onClick={() => setEdit({ role: 'opd', is_active: true })}><Plus /> {onlyOpd ? 'Akun OPD baru' : 'Akun baru'}</Button>} />
            <Tabs value={filters.tab ?? ''} onChange={(tab) => { setPicked([]); go({ tab: tab || undefined }); }} items={[
                { value: '', label: 'Semua akun' },
                { value: 'menunggu', label: 'Menunggu verifikasi', count: counts.pending },
                { value: 'admin', label: 'Admin OPD', count: counts.admin },
            ]} />
            <Card className="mt-4">
                <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row">
                    <SearchInput initial={filters.q} onSearch={(q) => go({ q })} placeholder="Cari nama, email, atau OPD" />
                    {options.roles.length > 1 && (
                        <Select className="sm:w-56" value={filters.role ?? ''} onChange={(e) => go({ role: e.target.value || undefined })} aria-label="Saring jenis akun">
                            <option value="">Semua jenis akun</option>
                            {options.roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                        </Select>
                    )}
                    {options.teams.length > 0 && (
                        <Select className="sm:w-72" value={filters.team ?? ''} onChange={(e) => go({ team: e.target.value || undefined })} aria-label="Saring tim">
                            <option value="">Semua tim</option>
                            {options.teams.map((t) => <option key={t.id} value={t.id}>{t.full_name}</option>)}
                        </Select>
                    )}
                </div>
                {picked.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gold-200 bg-gold-50 px-5 py-2.5">
                        <span className="text-sm font-semibold text-ink">{picked.length} akun dipilih</span>
                        <span className="flex gap-2">
                            <Button variant="ghost" size="sm" onClick={() => setPicked([])}>Batal pilih</Button>
                            <Button variant="danger" size="sm" onClick={() => setConfirmSpam(true)}><Trash2 /> Tandai spam</Button>
                        </span>
                    </div>
                )}
                <DataTable rows={users.data} rowKey={(u) => u.id} columns={columns} empty={<EmptyState icon={<UserCog />} title="Tidak ada akun">Ubah pencarian atau penyaring.</EmptyState>} />
                <Pagination page={users} />
            </Card>
            <p className="mt-3 text-sm text-slate-500">Akun OPD terverifikasi otomatis setelah permohonan pertamanya selesai. Admin OPD melihat dan bisa melanjutkan semua permohonan di OPD-nya.</p>
            {edit && <AccountDialog account={edit} options={options} onClose={() => setEdit(null)} />}
            {grant && <CapabilityDialog account={grant} options={inheritable} onClose={() => setGrant(null)} />}
            {confirmSpam && (
                <FormDialog onClose={() => setConfirmSpam(false)} size="sm" title={`Tandai ${picked.length} akun sebagai spam?`} submitLabel="Tandai spam" icon={<Trash2 />} danger onSubmit={markSpam}>
                    <p className="text-sm text-slate-600">Akun tanpa permohonan <b>dihapus permanen</b>. Akun yang sudah punya permohonan hanya dinonaktifkan, dan permohonannya tetap ada.</p>
                </FormDialog>
            )}
            {signOut && (
                <FormDialog onClose={() => setSignOut(null)} size="sm" title={`Keluarkan ${signOut.name}?`} submitLabel="Keluarkan" icon={<LogOut />} danger
                    onSubmit={() => router.post(`/admin/pengguna/${signOut.id}/keluarkan`, {}, { preserveScroll: true, onFinish: () => setSignOut(null) })}>
                    <p className="text-sm text-slate-600">Akun ini keluar dari semua HP dan komputer, misalnya karena perangkatnya hilang. Kata sandinya tidak berubah; bila sandinya mungkin diketahui orang lain, buat kata sandi baru lewat tombol ubah.</p>
                </FormDialog>
            )}
            <CredentialDialog />
        </AppLayout>
    );
}
