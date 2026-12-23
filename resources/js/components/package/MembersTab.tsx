import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import type { MemberGroup } from './types';

/** Tab "Anggota": koordinator, anggota, dan pengelola tugas tim ini beserta sub-timnya. Baca-saja; pengelola ditunjuk di halaman Tim dan sub-tim. */
export function MembersTab({ groups, canAssign }: { groups: MemberGroup[]; canAssign: boolean }) {
    return (
        <div className="space-y-4">
            <p className="text-sm text-slate-600">
                Tugas tim diubah anggota tim pemiliknya. Bila koordinator menunjuk pengelola tugas, hanya merekalah yang mengubah.
                {canAssign && <> Atur di <Link href="/tim" className="font-medium text-brand-800 underline">Tim dan sub-tim</Link>.</>}
            </p>
            {groups.map((g) => (
                <Card key={g.team} className="p-4">
                    <h3 className="text-sm font-semibold text-slate-900">{g.team}{g.is_own && <span className="ml-2 text-xs font-normal text-slate-500">pemilik tugas</span>}</h3>
                    {g.members.length === 0 ? <p className="mt-1 text-sm text-slate-500">Belum ada anggota.</p> : (
                        <ul className="mt-2 divide-y divide-slate-100 text-sm">
                            {g.members.map((m) => (
                                <li key={m.id} className="flex flex-wrap items-center gap-2 py-1.5">
                                    <span className={m.active ? 'text-slate-900' : 'text-slate-400 line-through'}>{m.name}</span>
                                    <Badge tone={m.role === 'koordinator' ? 'gold' : 'slate'}>{m.role === 'koordinator' ? 'Koordinator' : 'Anggota'}</Badge>
                                    {m.manager && <Badge tone="sky">Pengelola tugas</Badge>}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            ))}
        </div>
    );
}
