import { Link } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { Card, CardHeader } from '@/components/ui/card';
import { tc } from '@/lib/utils';

export interface CoordTeam {
    id: number; name: string; color: string;
    subteams: { name: string; active: number; members: number }[];
    requests: { id: number; ticket_no: string; title: string; done: number; total: number; stages: { name: string; team: string; status: string; assignee?: string | null }[] }[];
}

/** Pemantauan koordinator: kemajuan tim per permohonan dihitung dari langkah tim dan sub-timnya. Tanpa tombol tindakan. */
export function CoordinationCard({ t }: { t: CoordTeam }) {
    const c = tc(t.color);
    return (
        <Card>
            <CardHeader title={<span className="flex items-center gap-2"><Eye className="size-4 text-slate-500" /> Pantauan {t.name}</span>}
                description="Anda koordinator tim ini. Kemajuan dihitung otomatis dari langkah tim dan sub-tim; pekerjaannya dilakukan anggota." />
            {t.subteams.length > 0 && (
                <div className="flex flex-wrap gap-2 px-5 pb-4">
                    {t.subteams.map((x) => (
                        <span key={x.name} className="rounded-lg bg-slate-50 px-2.5 py-1 text-xs text-slate-600 ring-1 ring-slate-200">
                            {x.name.replace(/^Sub Tim /, '')}: <b className="tabular-nums text-slate-800">{x.active}</b> aktif · {x.members} anggota
                        </span>
                    ))}
                </div>
            )}
            {t.requests.length ? (
                <ul className="divide-y divide-slate-100 border-t border-slate-100">
                    {t.requests.map((r) => (
                        <li key={r.id}>
                            <Link href={`/permohonan/${r.id}`} className="block px-5 py-3 hover:bg-slate-50">
                                <div className="flex items-center gap-3">
                                    <span className="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{r.title}</span>
                                    <span className="shrink-0 text-xs tabular-nums text-slate-500">{r.done}/{r.total} langkah tim</span>
                                </div>
                                <div className="mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div className={c.dot} style={{ width: `${r.total ? (r.done / r.total) * 100 : 0}%` }} />
                                </div>
                                <p className="mt-1.5 truncate text-xs text-slate-500">
                                    <span className="tabular-nums">{r.ticket_no}</span> — {r.stages.filter((s) => !['done', 'skipped'].includes(s.status)).map((s) => `${s.name}${s.assignee ? ` (${s.assignee})` : ''}`).join(', ') || 'semua tahap tim selesai'}
                                </p>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="px-5 pb-5 text-sm text-slate-500">Tidak ada permohonan berjalan untuk tim ini.</p>
            )}
        </Card>
    );
}

