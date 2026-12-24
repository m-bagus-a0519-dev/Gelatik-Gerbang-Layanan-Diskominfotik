import { Badge } from '@/components/ui/badge';
import { StageStatusBadge } from '@/components/ui/misc';
import { cn, formatDateTime, tc } from '@/lib/utils';
import type { Definition } from '@/types';
import { StageActions } from './StageActions';
import { StageHandover } from './StageHandover';
import { StageInputs } from './StageInputs';
import { StageNotice } from './StageNotice';
import { StageParts } from './StageParts';
import type { PhaseData, StageData } from './types';

/** Daftar tahap per fase (tab "Tahap"). Fase selesai dilipat; fase belum dibuka menampilkan rencana tahapnya. */
export function StageList({ stages, phases, definition, onDecideItems }: { stages: StageData[]; phases: PhaseData[]; definition: Definition; onDecideItems: () => void }) {
    return (
        <div className="space-y-6">
            {phases.map((ph) => {
                const list = stages.filter((s) => s.phase === ph.key);
                const planned = definition.phases.find((d) => d.key === ph.key)?.stages ?? [];
                return (
                    <details key={ph.key} open={ph.status !== 'done'}>
                        <summary className="mb-2 flex cursor-pointer list-none items-center gap-2 text-sm font-semibold text-slate-800">
                            <span className="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Bagian {ph.position}</span> {ph.name}
                            {ph.status === 'done' && <span className="text-xs font-normal text-emerald-700">Selesai, klik untuk melihat</span>}
                        </summary>
                        {list.length === 0 ? (
                            <p className="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-500">
                                Belum dimulai. Rencana langkah: Verifikasi berkas, {planned.map((s) => s.name + (s.optional ? ' (opsional)' : '')).join(', ') || 'tanpa langkah tim'}, Konsolidasi.
                            </p>
                        ) : (
                            <ol className="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                                {list.map((s) => <StageRow key={s.id} s={s} onDecideItems={onDecideItems} />)}
                            </ol>
                        )}
                    </details>
                );
            })}
        </div>
    );
}

function StageRow({ s, onDecideItems }: { s: StageData; onDecideItems: () => void }) {
    const canAct = s.can_act && s.actions.length > 0;
    const when = (s.completed_at ? `Selesai ${formatDateTime(s.completed_at)}` : s.started_at ? `Mulai ${formatDateTime(s.started_at)}` : s.status === 'waiting' ? 'Menunggu langkah sebelumnya' : '')
        + (s.assignee ? ` · ${s.completed_at ? 'oleh' : 'dikerjakan'} ${s.assignee}` : '')
        + (s.opd_wait_seconds && s.opd_wait_seconds >= 3600 ? ` · menunggu OPD ${waitLabel(s.opd_wait_seconds)}` : '');
    return (
        <li className={cn('px-4 py-3.5', canAct && 'bg-brand-50/30')}>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className={cn('size-2.5 shrink-0 rounded-full', tc(s.type === 'team' ? s.team.color : 'violet').dot)} />
                <span className="font-semibold text-slate-900">{s.name}</span>
                <span className="text-sm text-slate-500">{s.team.name}</span>
                {s.optional && <Badge>{s.selected === false ? 'Opsional, tidak dipilih' : 'Opsional'}</Badge>}
                {s.gap && <Badge tone="gold">Masa jeda</Badge>}
                <span className="ml-auto"><StageStatusBadge status={s.status} /></span>
            </div>
            {when && <div className="mt-1 pl-5 text-xs text-slate-500">{when}</div>}
            {s.handover_note && <p className="mt-2 ml-5 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700"><span className="font-medium">Catatan serah terima:</span> {s.handover_note}</p>}
            {s.inputs && s.inputs.length > 0 && <StageInputs inputs={s.inputs} />}
            <StageHandover s={s} />
            <div className="ml-5"><StageParts stage={s} /></div>
            {canAct && (
                <div className="mt-3 ml-5 space-y-2">
                    <StageNotice s={s} />
                    <StageActions stage={s} onDecideItems={onDecideItems} />
                </div>
            )}
        </li>
    );
}

/** Lama menunggu OPD dalam hari atau jam (dihitung terpisah dari waktu kerja tim). */
function waitLabel(sec: number): string {
    return sec >= 86400 ? `${Math.round(sec / 86400)} hari` : `${Math.round(sec / 3600)} jam`;
}
