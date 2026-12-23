import { DndContext, DragOverlay, PointerSensor, useDraggable, useDroppable, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { FileCheck2, Flag, GripVertical, Link2, Plus } from 'lucide-react';
import { useState } from 'react';
import { columns, flowFeature, moveToColumn, needsVerification, type TeamInfo } from '@/lib/flow';
import type { Issue } from '@/lib/flow-validate';
import { cn, openedByLabel, tc } from '@/lib/utils';
import type { Definition, PhaseDef, StageDef } from '@/types';

export type Selection = { type: 'stage'; key: string } | { type: 'phase'; key: string } | { type: 'service' };

/**
 * Mode kolom langkah: tahap dalam satu kolom berjalan bersamaan; kolom berikutnya menunggu kolom sebelumnya.
 * Menyeret tahap ke kolom lain mengubah "syarat mulai"-nya. Tahap dengan syarat khusus diberi tanda tautan.
 */
export function ColumnEditor({ def, teams, issues, selection, onSelect, onChange, onAddStage, readOnly }: {
    def: Definition; teams: Record<string, TeamInfo>; issues: Issue[]; selection: Selection; onSelect: (s: Selection) => void;
    onChange: (d: Definition) => void; onAddStage: (phaseKey: string, col: number) => void; readOnly?: boolean;
}) {
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 5 } }));
    const [dragging, setDragging] = useState<StageDef | null>(null);
    // Hanya masalah yang menahan terbit yang diberi garis merah; peringatan tampil di daftar pemeriksaan.
    const issueKeys = new Set(issues.filter((i) => i.level !== 'warning').map((i) => i.stage).filter(Boolean));

    const onDragEnd = (e: DragEndEvent) => {
        setDragging(null);
        if (!e.over) return;
        const [phaseKey, col] = String(e.over.id).split(':');
        const stageKey = String(e.active.id);
        const pi = def.phases.findIndex((p) => p.key === phaseKey);
        const from = def.phases.findIndex((p) => p.stages.some((s) => s.key === stageKey));
        if (pi < 0 || from < 0) return;
        const phases = [...def.phases];
        if (from !== pi) {
            // pindah antarfase: lepas semua garis lama
            const st = phases[from].stages.find((s) => s.key === stageKey)!;
            phases[from] = { ...phases[from], stages: phases[from].stages.filter((s) => s.key !== stageKey).map((s) => ({ ...s, after: (s.after ?? []).filter((a) => a !== stageKey) })) };
            phases[pi] = { ...phases[pi], stages: [...phases[pi].stages, { ...st, after: ['ver'] }] };
        }
        phases[pi] = moveToColumn(phases[pi], stageKey, Number(col));
        onChange({ ...def, phases });
    };

    return (
        <DndContext sensors={sensors} onDragStart={(e) => setDragging(def.phases.flatMap((p) => p.stages).find((s) => s.key === e.active.id) ?? null)} onDragEnd={onDragEnd}>
            <div className="space-y-4">
                {def.phases.map((phase, pi) => (
                    <PhaseRow key={phase.key} phase={phase} index={pi} def={def} teams={teams} issueKeys={issueKeys} selection={selection} onSelect={onSelect} onAddStage={onAddStage} readOnly={readOnly} />
                ))}
            </div>
            <DragOverlay>{dragging && <StageCard s={dragging} team={teams[dragging.team]} dragging />}</DragOverlay>
        </DndContext>
    );
}

function PhaseRow({ phase, index, def, teams, issueKeys, selection, onSelect, onAddStage, readOnly }: {
    phase: PhaseDef; index: number; def: Definition; teams: Record<string, TeamInfo>; issueKeys: Set<string | undefined>; selection: Selection;
    onSelect: (s: Selection) => void; onAddStage: (p: string, c: number) => void; readOnly?: boolean;
}) {
    const cols = columns(phase);
    const phaseSelected = selection.type === 'phase' && selection.key === phase.key;
    return (
        <div>
            {index > 0 && (
                <div className="flex items-center gap-3 py-2 pl-4">
                    <span className="h-6 w-0.5 bg-gold-400" />
                    <span className="rounded-full bg-gold-50 px-3 py-1 text-xs font-semibold text-gold-600 ring-1 ring-gold-200">
                        {phase.opened_by === 'opd' ? `Titik tunggu OPD: ${phase.opening_card?.title || 'kartu pembuka belum diberi judul'}` : openedByLabel[phase.opened_by]}
                    </span>
                    {phase.opened_by === 'opd' && flowFeature('pengingat_titik_tunggu') && (
                        <span className="text-xs text-slate-500">pengingat tiap {phase.wait?.remind_days ?? 14} hari, batas {phase.wait?.deadline_days ?? 90} hari</span>
                    )}
                    {def.phases[index - 1].gap_stages?.length ? (
                        <span className="text-xs text-slate-500">Masa jeda: {def.phases[index - 1].gap_stages!.map((g) => g.name).join(', ')}</span>
                    ) : null}
                </div>
            )}
            <section className={cn('rounded-2xl bg-white ring-1 shadow-soft', phaseSelected ? 'ring-2 ring-brand-500' : 'ring-slate-200')}>
                <button onClick={() => onSelect({ type: 'phase', key: phase.key })} className="flex w-full items-center gap-2 border-b border-slate-100 px-4 py-2.5 text-left hover:bg-slate-50/60">
                    <span className="rounded-md bg-brand-900 px-1.5 py-0.5 text-[11px] font-semibold text-white">Fase {index + 1}</span>
                    <span className="text-sm font-semibold text-slate-900">{phase.name}</span>
                    <span className="ml-auto text-xs text-slate-500">Hasil: {phase.result_label || '—'}</span>
                </button>
                <div className="flex gap-3 overflow-x-auto p-4 scrollbar-thin">
                    {cols.map((col, ci) => (
                        <Column key={ci} id={`${phase.key}:${ci}`} label={ci === 0 ? 'Langkah 1' : `Langkah ${ci + 1}`} hint={ci === 0 ? 'Bersamaan dengan verifikasi' : `Setelah langkah ${ci}`} readOnly={readOnly}
                            onAdd={() => onAddStage(phase.key, ci)}>
                            {ci === 0 && <FixedCard kind="ver" auto={def.verification_mode === 'auto'} skip={!needsVerification(def, phase)} />}
                            {col.stages.map((s) => (
                                <Draggable key={s.key} id={s.key} disabled={readOnly}>
                                    <StageCard s={s} team={teams[s.team]} custom={col.custom.has(s.key) && ci > 0} issue={issueKeys.has(s.key)}
                                        selected={selection.type === 'stage' && selection.key === s.key} onClick={() => onSelect({ type: 'stage', key: s.key })} />
                                </Draggable>
                            ))}
                        </Column>
                    ))}
                    {!readOnly && (
                        <Column id={`${phase.key}:${cols.length}`} label={`Langkah ${cols.length + 1}`} hint="Seret tahap ke sini" ghost onAdd={() => onAddStage(phase.key, cols.length)} />
                    )}
                    <div className="flex w-52 shrink-0 flex-col">
                        <p className="mb-2 text-xs font-semibold text-slate-500">{phase.closing === 'team' ? 'Ditutup tim' : 'Titik resmi'}</p>
                        <FixedCard kind="kons" label={phase.result_label} team={phase.closing === 'team'} />
                        {(phase.gap_stages ?? []).map((s) => (
                            <div key={s.key} className="mt-2">
                                <StageCard s={s} team={teams[s.team]} gap issue={issueKeys.has(s.key)} selected={selection.type === 'stage' && selection.key === s.key} onClick={() => onSelect({ type: 'stage', key: s.key })} />
                            </div>
                        ))}
                    </div>
                </div>
            </section>
        </div>
    );
}

function Column({ id, label, hint, children, onAdd, ghost, readOnly }: { id: string; label: string; hint: string; children?: React.ReactNode; onAdd: () => void; ghost?: boolean; readOnly?: boolean }) {
    const { setNodeRef, isOver } = useDroppable({ id });
    return (
        <div ref={setNodeRef} className={cn('flex w-52 shrink-0 flex-col rounded-xl p-2 transition-colors', isOver ? 'bg-brand-50 ring-2 ring-brand-300' : ghost ? 'border border-dashed border-slate-300' : 'bg-slate-50')}>
            <div className="mb-2 px-1">
                <p className="text-xs font-semibold text-slate-700">{label}</p>
                <p className="text-[11px] text-slate-500">{hint}</p>
            </div>
            <div className="flex flex-1 flex-col gap-2">{children}</div>
            {!readOnly && (
                <button onClick={onAdd} className="mt-2 flex items-center justify-center gap-1 rounded-lg py-1.5 text-xs font-medium text-slate-500 hover:bg-white hover:text-brand-800">
                    <Plus className="size-3.5" /> Tahap
                </button>
            )}
        </div>
    );
}

function Draggable({ id, children, disabled }: { id: string; children: React.ReactNode; disabled?: boolean }) {
    const { setNodeRef, listeners, attributes, isDragging } = useDraggable({ id, disabled });
    return (
        <div ref={setNodeRef} {...listeners} {...attributes} className={cn(isDragging && 'opacity-30')}>
            {children}
        </div>
    );
}

/**
 * Titik tetap di tiap fase. Verifikasi hanya berjalan bila ada isian bertanda periksa (atau tahap opsional yang harus
 * diklasifikasi); titik resmi = hasil resmi oleh Tim Verifikasi, atau ditutup tim tanpa konsolidasi.
 */
function FixedCard({ kind, auto, skip, label, team }: { kind: 'ver' | 'kons'; auto?: boolean; skip?: boolean; label?: string; team?: boolean }) {
    const Icon = kind === 'ver' ? FileCheck2 : Flag;
    const muted = (kind === 'ver' && skip) || (kind === 'kons' && team);
    const sub = kind === 'ver'
        ? (auto ? 'Diloloskan otomatis (darurat)' : skip ? 'Dilewati: tidak ada isian diperiksa' : 'Tim Verifikasi memeriksa isian bertanda')
        : `${label || 'Hasil akhir'}${team ? ', dikirim tim' : ''}`;
    return (
        <div className={cn('flex items-start gap-2 rounded-lg px-3 py-2.5 ring-1', muted ? 'bg-slate-50 ring-slate-200' : 'bg-violet-50 ring-violet-200')}>
            <Icon className={cn('mt-0.5 size-4 shrink-0', muted ? 'text-slate-400' : 'text-violet-600')} />
            <div className="min-w-0">
                <p className={cn('text-[13px] font-semibold', muted ? 'text-slate-600' : 'text-violet-900')}>{kind === 'ver' ? 'Verifikasi berkas' : team ? 'Penutupan oleh tim' : 'Hasil akhir'}</p>
                <p className={cn('text-[11px] leading-snug', muted ? 'text-slate-500' : 'text-violet-700')}>{sub}</p>
            </div>
        </div>
    );
}

export function StageCard({ s, team, selected, onClick, custom, issue, gap, dragging }: {
    s: StageDef; team?: TeamInfo; selected?: boolean; onClick?: () => void; custom?: boolean; issue?: boolean; gap?: boolean; dragging?: boolean;
}) {
    const c = tc(team?.color);
    return (
        <div
            onClick={onClick}
            className={cn(
                'group flex cursor-pointer items-start gap-2 rounded-lg bg-white px-2.5 py-2.5 ring-1 transition-shadow',
                s.optional ? 'border border-dashed border-slate-400 ring-transparent' : 'ring-slate-200',
                selected && 'ring-2 ring-brand-500',
                issue && !selected && 'ring-2 ring-rose-300',
                dragging && 'w-48 shadow-lift',
                'hover:shadow-soft',
            )}
        >
            <GripVertical className="mt-0.5 size-3.5 shrink-0 text-slate-300 group-hover:text-slate-400" />
            <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', c.dot)} />
            <div className="min-w-0 flex-1">
                <p className="truncate text-[13px] font-semibold text-slate-900">{s.name || 'Tahap baru'}</p>
                <p className="truncate text-[11px] text-slate-500">{team ? team.name.replace(/^(Tim|Sub Tim) /, '') : 'Pilih tim'}</p>
                <div className="mt-1 flex flex-wrap gap-1">
                    {s.optional && <span className="rounded bg-slate-100 px-1 text-[10px] font-medium text-slate-600">Opsional</span>}
                    {gap && <span className="rounded bg-gold-50 px-1 text-[10px] font-medium text-gold-600">Masa jeda</span>}
                    {custom && <span className="inline-flex items-center gap-0.5 rounded bg-brand-50 px-1 text-[10px] font-medium text-brand-700"><Link2 className="size-2.5" /> Syarat khusus</span>}
                </div>
            </div>
        </div>
    );
}
