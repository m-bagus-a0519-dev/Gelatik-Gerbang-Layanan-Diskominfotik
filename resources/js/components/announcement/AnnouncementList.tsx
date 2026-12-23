import { Link } from '@inertiajs/react';
import { CalendarDays, CheckCircle2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { timeAgo } from '@/lib/utils';
import { kindTone, period, type AnnouncementRow } from './types';

/** Baris-baris pemberitahuan. Peran internal melihat jumlah OPD yang sudah konfirmasi; OPD melihat status konfirmasinya. */
export function AnnouncementList({ items, internal }: { items: AnnouncementRow[]; internal: boolean }) {
    return (
        <div className="divide-y divide-slate-100">
            {items.map((a) => (
                <Link key={a.id} href={`/pemberitahuan/${a.id}`} className="flex flex-col gap-2 px-5 py-4 hover:bg-slate-50 sm:flex-row sm:items-center sm:gap-4">
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge tone={kindTone[a.kind] ?? 'slate'}>{a.kind_label}</Badge>
                            {a.cancelled && <Badge tone="red">Dibatalkan</Badge>}
                        </div>
                        <p className={`mt-1.5 font-medium ${a.cancelled ? 'text-slate-400 line-through' : 'text-slate-900'}`}>{a.title}</p>
                        <p className="mt-0.5 text-sm text-slate-500">
                            {a.sender}
                            {internal && a.created_by ? `, dikirim ${a.created_by}` : ''} · {timeAgo(a.created_at)}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap items-center gap-3 text-sm text-slate-600">
                        {period(a) && <span className="inline-flex items-center gap-1.5"><CalendarDays className="size-4 text-slate-400" />{period(a)}</span>}
                        {internal && a.target_count !== null && (
                            <span className="tabular-nums">{a.needs_ack ? `${a.ack_count}/${a.target_count} OPD konfirmasi` : `${a.target_count} OPD`}</span>
                        )}
                        {!internal && a.needs_ack && (a.acknowledged
                            ? <span className="inline-flex items-center gap-1 text-emerald-700"><CheckCircle2 className="size-4" /> Sudah dikonfirmasi</span>
                            : !a.cancelled && <Badge tone="amber" dot>Mohon konfirmasi</Badge>)}
                    </div>
                </Link>
            ))}
        </div>
    );
}
