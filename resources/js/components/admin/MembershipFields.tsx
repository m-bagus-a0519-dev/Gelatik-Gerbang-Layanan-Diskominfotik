import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/ui/form';
import type { AccountOptions, Membership } from './account-types';

/** Baris keanggotaan tim di formulir akun pegawai: tim atau sub-tim beserta perannya. */
export function MembershipFields({ rows, teams, errors, onChange }: {
    rows: Membership[]; teams: AccountOptions['teams']; errors: Record<string, string>; onChange: (rows: Membership[]) => void;
}) {
    const setRow = (i: number, patch: Partial<Membership>) => onChange(rows.map((r, n) => (n === i ? { ...r, ...patch } : r)));
    return (
        <div className="sm:col-span-2">
            <p className="text-sm font-medium text-slate-700">Keanggotaan tim</p>
            <p className="mb-2 text-xs text-slate-500">Anggota mengerjakan langkah unitnya (Tim Verifikasi: verifikasi berkas). Koordinator memantau tim beserta sub-timnya.</p>
            <div className="space-y-2">
                {rows.map((r, i) => (
                    <div key={i} className="flex flex-wrap items-start gap-2">
                        <div className="min-w-0 flex-1">
                            <Select aria-label={`Tim ${i + 1}`} value={r.team_id} onChange={(e) => setRow(i, { team_id: e.target.value ? Number(e.target.value) : '' })}>
                                <option value="">Pilih tim atau sub-tim</option>
                                {teams.map((t) => <option key={t.id} value={t.id}>{t.full_name}</option>)}
                            </Select>
                            {errors[`memberships.${i}.team_id`] && <p className="mt-1 text-xs font-medium text-rose-600">{errors[`memberships.${i}.team_id`]}</p>}
                        </div>
                        <Select className="w-40" aria-label={`Peran di tim ${i + 1}`} value={r.role} onChange={(e) => setRow(i, { role: e.target.value as Membership['role'] })}>
                            <option value="anggota">Anggota</option>
                            <option value="koordinator">Koordinator</option>
                        </Select>
                        <Button variant="ghost" size="icon" aria-label={`Hapus keanggotaan ${i + 1}`} onClick={() => onChange(rows.filter((_, n) => n !== i))}><Trash2 /></Button>
                    </div>
                ))}
                <Button variant="ghost" size="sm" onClick={() => onChange([...rows, { team_id: '', role: 'anggota' }])}><Plus /> Tambah keanggotaan</Button>
            </div>
        </div>
    );
}
