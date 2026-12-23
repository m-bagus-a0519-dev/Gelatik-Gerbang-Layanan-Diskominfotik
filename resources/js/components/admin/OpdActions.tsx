import { router } from '@inertiajs/react';
import { BadgeCheck, ShieldCheck, ShieldOff } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Account } from './account-types';

/** Tombol cepat akun OPD di daftar: verifikasi manual, tunjuk atau cabut Admin OPD (docs/18 §2). */
export function OpdActions({ account: u }: { account: Account }) {
    const opts = { preserveScroll: true };
    if (u.role !== 'opd' || !u.is_active) return null;
    const setAdmin = (value: boolean) => router.put(`/admin/pengguna/${u.id}/admin-opd`, { value }, opts);
    return (
        <>
            {(u.level?.key === 'unverified' || u.level?.key === 'unconfirmed') && (
                <Button variant="soft" size="sm" onClick={() => router.post(`/admin/pengguna/${u.id}/verifikasi`, {}, opts)}><BadgeCheck /> Verifikasi</Button>
            )}
            {u.level?.key === 'admin'
                ? <Button variant="ghost" size="sm" onClick={() => setAdmin(false)}><ShieldOff /> Cabut Admin OPD</Button>
                : <Button variant="ghost" size="sm" onClick={() => setAdmin(true)}><ShieldCheck /> Jadikan Admin OPD</Button>}
        </>
    );
}
