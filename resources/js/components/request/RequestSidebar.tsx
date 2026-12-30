import { Badge } from '@/components/ui/badge';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { KeyValueList } from '@/components/ui/key-value';
import { StageStatusBadge } from '@/components/ui/misc';
import { cn, formatDateTime, tc, timeAgo } from '@/lib/utils';
import { StageActions } from './StageActions';
import { StageMaterials } from './StageMaterials';
import { StageNotice } from './StageNotice';
import { StageParts } from './StageParts';
import type { RequestDetail, StageData } from './types';

/** Kolom kanan halaman permohonan: panel "Tindakan Anda" (internal), ringkasan, dan tim terlibat (OPD). */

export function ActionPanel({ stages, onDecideItems }: { stages: StageData[]; onDecideItems: () => void }) {
    return (
        <Card className={stages.length ? 'ring-brand-200' : ''}>
            <CardHeader title="Tindakan Anda" description={stages.length ? 'Langkah yang bisa Anda kerjakan sekarang.' : 'Tidak ada langkah yang menunggu Anda.'} />
            {stages.length > 0 && (
                <div className="space-y-4 border-t border-slate-100 p-5">
                    {stages.map((s) => (
                        <div key={s.id} className="space-y-3">
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex min-w-0 items-center gap-2">
                                    <span className={cn('size-2 rounded-full', tc(s.type === 'team' ? s.team.color : 'violet').dot)} />
                                    <span className="truncate text-sm font-semibold text-slate-900">{s.name}</span>
                                </span>
                                <StageStatusBadge status={s.status} />
                            </div>
                            <StageNotice s={s} />
                            <StageMaterials s={s} />
                            <StageParts stage={s} />
                            <StageActions stage={s} onDecideItems={onDecideItems} />
                        </div>
                    ))}
                </div>
            )}
        </Card>
    );
}

export function SummaryCard({ r }: { r: RequestDetail['request'] }) {
    return (
        <Card>
            <CardHeader title="Ringkasan" />
            <CardBody>
                <KeyValueList items={[
                    ['Bagian', `${r.phase ?? '—'} (${r.phase_position ?? 1} dari ${r.phase_count})`],
                    ['Kemajuan', `${r.progress}%`],
                    ['Perangkat Daerah', r.opd.name],
                    ['Pemohon', r.applicant_level
                        ? <span className="flex flex-col items-end gap-1">{r.user}<Badge tone={r.applicant_level.tone}>{r.applicant_level.label}</Badge></span>
                        : r.user],
                    ['Diajukan', formatDateTime(r.submitted_at)],
                    ['Pembaruan terakhir', timeAgo(r.updated_at)],
                    ...(r.completed_at ? [['Ditutup', formatDateTime(r.completed_at)] as [string, string]] : []),
                ]} />
            </CardBody>
        </Card>
    );
}

export function TeamProgress({ stages }: { stages: StageData[] }) {
    return (
        <Card>
            <CardHeader title="Tim yang terlibat" />
            <ul className="space-y-2.5 px-5 pb-5">
                {stages.filter((s) => s.type === 'team').map((s) => (
                    <li key={s.id} className="flex items-center justify-between gap-2 text-sm">
                        <span className="flex min-w-0 items-center gap-2">
                            <span className={cn('size-2 shrink-0 rounded-full', tc(s.team.color).dot)} />
                            <span className="truncate text-slate-700">{s.name}</span>
                        </span>
                        <StageStatusBadge status={s.status} />
                    </li>
                ))}
            </ul>
        </Card>
    );
}
