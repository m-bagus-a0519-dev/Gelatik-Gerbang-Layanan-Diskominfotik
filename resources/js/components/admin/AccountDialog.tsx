import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Select } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { Account, AccountOptions, Membership } from './account-types';
import { MembershipFields } from './MembershipFields';
import { SupervisionScopeFields, type SupervisionMode } from './SupervisionScopeFields';

/** Formulir akun baru/ubah akun. Pilihan jenis akun sudah disaring server menurut kewenangan pembukanya. */
export function AccountDialog({ account, options, onClose }: { account: Partial<Account>; options: AccountOptions; onClose: () => void }) {
    const { roles, teams, bidangs, opds, canSupervision } = options;
    const [typePassword, setTypePassword] = useState(false);
    const form = useForm({
        name: account.name ?? '', email: account.email ?? '', role: account.role ?? 'opd', title: account.title ?? '', opd_id: account.opd_id ?? '',
        memberships: (account.memberships ?? []) as Membership[],
        supervision_mode: (account.supervision_mode ?? 'none') as SupervisionMode,
        supervision_bidangs: account.supervision_bidangs ?? [],
        supervision_team_ids: account.supervision_team_ids ?? [],
        is_active: account.is_active ?? true, password: '', random_password: false,
    });
    const submit = () => (account.id
        ? form.put(`/admin/pengguna/${account.id}`, { onSuccess: onClose, preserveScroll: true })
        : form.post('/admin/pengguna', { onSuccess: onClose, preserveScroll: true }));
    const isPegawai = form.data.role === 'pegawai';
    return (
        <FormDialog onClose={onClose} size="lg" title={account.id ? `Ubah akun ${account.name}` : roles.length === 1 ? 'Akun OPD baru' : 'Akun baru'} submitLabel="Simpan" icon={<Save />} processing={form.processing} onSubmit={submit}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Nama" required error={form.errors.name}><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field label="Email" required error={form.errors.email}><Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
                {roles.length > 1 && (
                    <Field label="Jenis akun" required error={form.errors.role}>
                        <Select value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>{roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}</Select>
                    </Field>
                )}
                <Field label="Jabatan" className={roles.length > 1 ? undefined : 'sm:col-span-2'}><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Field>
                {isPegawai && <MembershipFields rows={form.data.memberships} teams={teams} errors={form.errors as Record<string, string>} onChange={(rows) => form.setData('memberships', rows)} />}
                {isPegawai && canSupervision && (
                    <SupervisionScopeFields
                        mode={form.data.supervision_mode}
                        bidangs={form.data.supervision_bidangs}
                        teamIds={form.data.supervision_team_ids}
                        allBidangs={bidangs}
                        teams={teams}
                        onModeChange={(m) => form.setData('supervision_mode', m)}
                        onBidangsChange={(b) => form.setData('supervision_bidangs', b)}
                        onTeamIdsChange={(ids) => form.setData('supervision_team_ids', ids)}
                    />
                )}
                {isPegawai && !canSupervision && account.supervision_label && (
                    <p className="text-xs text-slate-500 sm:col-span-2">Lingkup pengawasan: {account.supervision_label}. Hanya superadmin yang bisa mengubahnya.</p>
                )}
                {form.data.role === 'opd' && (
                    <Field label="Perangkat Daerah" required className="sm:col-span-2" error={form.errors.opd_id}>
                        <Select value={form.data.opd_id} onChange={(e) => form.setData('opd_id', e.target.value)}>
                            <option value="">Pilih OPD</option>
                            {opds.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                        </Select>
                    </Field>
                )}
                <div className="space-y-2 sm:col-span-2">
                    <p className="text-sm font-medium text-slate-700">Kata sandi</p>
                    {account.id ? (
                        <Checkbox checked={form.data.random_password} onChange={(v) => form.setData('random_password', v)} label="Buat kata sandi baru"
                            description="Untuk pengguna yang lupa. Kata sandi acak ditampilkan sekali setelah disimpan, dan ia dikeluarkan dari semua perangkat." />
                    ) : typePassword ? (
                        <Field error={form.errors.password} hint="Minimal 8 karakter.">
                            <Input type="password" autoComplete="new-password" aria-label="Kata sandi awal" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                        </Field>
                    ) : (
                        <p className="text-sm text-slate-600">
                            Dibuat acak dan ditampilkan sekali setelah disimpan. <Button variant="ghost" size="sm" onClick={() => setTypePassword(true)}>Ketik sendiri</Button>
                        </p>
                    )}
                </div>
                <div className="sm:col-span-2">
                    <Checkbox checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} label="Akun aktif" />
                    {form.errors.is_active && <p className="mt-1 text-xs font-medium text-rose-600">{form.errors.is_active}</p>}
                    {roles.length === 1 && form.errors.role && <p className="mt-1 text-xs font-medium text-rose-600">{form.errors.role}</p>}
                </div>
            </div>
        </FormDialog>
    );
}
