import { Link } from '@inertiajs/react';
import { StageStatusBadge } from '@/components/ui/misc';
import { cn, tc } from '@/lib/utils';

/** Satu tahap di antrean beranda internal (antrean kerja, menunggu OPD, tugas akan datang). */
export interface StageRow {
    id: number; name: string; status: string; notice?: string | null; type: string; team: string; color: string; since: string;
    assignee?: string | null; mine?: boolean;
    /** Layanan darurat. fill: Tim Verifikasi mengisi formulir untuk pemohon tanpa akun. */
    emergency?: boolean; fill?: boolean;
    request: { id: number; ticket_no: string; title: string; opd: string; service: string };
}

export function StageItem({ s, compact, showTeam }: { s: StageRow; compact?: boolean; showTeam?: boolean }) {
    return (
        <li>
            <Link href={`/permohonan/${s.request.id}`} className="flex items-center gap-4 px-5 py-3.5 hover:bg-slate-50">
                <span className={cn('h-9 w-1 shrink-0 rounded-full', tc(s.type === 'team' ? s.color : 'violet').dot)} />
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-slate-900">{s.name}</span>
                    <span className="block truncate text-xs text-slate-500">
                        <span className="tabular-nums">{s.request.ticket_no}</span> — {s.request.title} ({s.request.opd})
                    </span>
                    {(showTeam || s.assignee) && (
                        <span className="mt-0.5 block truncate text-xs text-slate-400">
                            {showTeam && s.team}{showTeam && s.assignee ? ' · ' : ''}{s.assignee && (s.mine ? 'Anda yang mengerjakan' : `Dikerjakan ${s.assignee}`)}
                        </span>
                    )}
                </span>
                {!compact && (
                    <span className="flex shrink-0 flex-col items-end gap-1">
                        <StageStatusBadge status={s.status} />
                        {s.notice === 'berkas_dikembalikan' && <span className="text-[11px] font-medium text-amber-700">Berkas dikembalikan ke OPD</span>}
                        {s.notice === 'menunggu_tinjauan' && <span className="text-[11px] font-medium text-slate-500">Menunggu tinjauan tim lain</span>}
                    </span>
                )}
            </Link>
        </li>
    );
}
