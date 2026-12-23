import { CheckCircle2, CircleDashed, SkipForward, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/utils';
import { CompletePartDialog, DesignateDialog, SkipPartDialog } from './dialogs/PartDialogs';
import type { StageData, WorkPart } from './types';

/**
 * Bagian sub-tim dan penunjukan satu tugas tim di halaman permohonan. Menampilkan siapa yang ditunjuk (penanda, bukan kunci),
 * tombol selesaikan/lewati/tunjuk sesuai hak, dan bagian yang sudah selesai beserta penyelesainya.
 */
export function StageParts({ stage }: { stage: StageData }) {
    const w = stage.work;
    const [dlg, setDlg] = useState<{ kind: 'done' | 'skip' | 'designate'; part: WorkPart | null } | null>(null);
    if (!w || (w.parts.length === 0 && !w.can_designate && w.designated.length === 0)) return null;
    const close = () => setDlg(null);
    return (
        <div className="mt-2 space-y-2 rounded-xl bg-slate-50 p-3 text-sm ring-1 ring-slate-200">
            {w.parts.length === 0 && <Designated label="Ditunjuk" people={w.designated} me={w.i_am_designated} onEdit={w.can_designate ? () => setDlg({ kind: 'designate', part: null }) : undefined} />}
            {w.parts.length > 0 && <p className="text-xs font-semibold text-slate-600">Dibagi ke sub-tim · selesai otomatis bila semua bagian selesai</p>}
            {w.parts.map((p) => (
                <div key={p.key} className="rounded-lg bg-white p-3 ring-1 ring-slate-200">
                    <div className="flex flex-wrap items-center gap-2">
                        {p.status === 'done' ? <CheckCircle2 className="size-4 text-emerald-600" /> : p.status === 'skipped' ? <SkipForward className="size-4 text-slate-400" /> : <CircleDashed className="size-4 text-amber-600" />}
                        <span className="font-medium text-slate-900">{p.name}</span>
                        <span className="text-xs text-slate-500">{p.team}</span>
                        {p.status === 'skipped' && <Badge>Dilewati</Badge>}
                        <span className="ml-auto flex flex-wrap gap-1.5">
                            {p.can_complete && <Button size="sm" onClick={() => setDlg({ kind: 'done', part: p })}>Selesaikan bagian</Button>}
                            {p.can_skip && <Button size="sm" variant="ghost" onClick={() => setDlg({ kind: 'skip', part: p })}>Lewati</Button>}
                        </span>
                    </div>
                    {p.status === 'pending' && <Designated label="Ditunjuk" people={p.designated} me={p.i_am_designated} onEdit={p.can_designate ? () => setDlg({ kind: 'designate', part: p }) : undefined} />}
                    {p.status === 'done' && <p className="mt-1 text-xs text-slate-500">Selesai {formatDateTime(p.at)}{p.by ? ` oleh ${p.by}` : ''}{p.note ? ` — ${p.note}` : ''}</p>}
                    {p.status === 'skipped' && <p className="mt-1 text-xs text-slate-500">Dilewati{p.by ? ` oleh ${p.by}` : ''}: {p.skip_reason}</p>}
                    {p.draft && p.status === 'pending' && <p className="mt-1 text-xs text-sky-700">Ada draf tersimpan{p.draft.saved_by ? ` (${p.draft.saved_by})` : ''}.</p>}
                </div>
            ))}
            {dlg?.kind === 'done' && dlg.part && <CompletePartDialog stage={stage} part={dlg.part} onClose={close} />}
            {dlg?.kind === 'skip' && dlg.part && <SkipPartDialog stage={stage} part={dlg.part} onClose={close} />}
            {dlg?.kind === 'designate' && (
                <DesignateDialog stage={stage} partKey={dlg.part?.key ?? null} title={dlg.part ? `Tunjuk untuk bagian "${dlg.part.name}"` : `Tunjuk untuk "${stage.name}"`}
                    current={dlg.part ? dlg.part.designated : w.designated} candidates={dlg.part ? dlg.part.candidates : w.candidates} onClose={close} />
            )}
        </div>
    );
}

function Designated({ label, people, me, onEdit }: { label: string; people: { id: number; name: string }[]; me: boolean; onEdit?: () => void }) {
    if (people.length === 0 && !onEdit) return null;
    return (
        <p className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
            {people.length > 0 ? <>{label}: <b className="font-medium text-slate-800">{people.map((p) => p.name).join(', ')}</b>{me && <Badge tone="green">Anda</Badge>}</> : <span className="text-slate-500">Belum ada yang ditunjuk (opsional).</span>}
            {onEdit && <button type="button" onClick={onEdit} className="inline-flex items-center gap-1 font-medium text-brand-800 hover:underline"><UserPlus className="size-3.5" /> {people.length ? 'Ubah' : 'Tunjuk'}</button>}
        </p>
    );
}
