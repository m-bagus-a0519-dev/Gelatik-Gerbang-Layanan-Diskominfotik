import { Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import { Switch } from '@/components/ui/switch';
import { flowFeature, type TeamInfo } from '@/lib/flow';
import { cn, showWhenLabel, tc } from '@/lib/utils';
import type { Definition, StageDef } from '@/types';
import type { Selection } from './ColumnEditor';
import { PanelSection } from './PanelSection';
import { StageTiming } from './StageTiming';

/** Panel pengaturan satu tahap: tim & paket pengerjanya, kapan mulai, dan wajib/opsional. */
export function StagePanel({ def, stageKey, teams, readOnly, onChange, onDelete, onSelect }: {
    def: Definition; stageKey: string; teams: TeamInfo[]; readOnly?: boolean; onChange: (d: Definition) => void; onDelete: () => void; onSelect: (s: Selection) => void;
}) {
    const pi = def.phases.findIndex((p) => p.stages.some((s) => s.key === stageKey) || (p.gap_stages ?? []).some((s) => s.key === stageKey));
    const phase = def.phases[pi];
    if (!phase) return null;
    const isGap = (phase.gap_stages ?? []).some((s) => s.key === stageKey);
    const stage = (isGap ? phase.gap_stages! : phase.stages).find((s) => s.key === stageKey)!;
    const team = teams.find((t) => t.code === stage.team);
    const pkg = team?.packages.find((p) => p.code === stage.package);

    const set = (patch: Partial<StageDef>) => {
        const upd = (list: StageDef[]) => list.map((s) => (s.key === stage.key ? { ...s, ...patch } : s));
        onChange({ ...def, phases: def.phases.map((p, i) => (i !== pi ? p : isGap ? { ...p, gap_stages: upd(p.gap_stages ?? []) } : { ...p, stages: upd(p.stages) })) });
    };
    const toggleGap = (v: boolean) => {
        const st = { ...stage, after: v ? undefined : ['ver'] };
        onChange({ ...def, phases: def.phases.map((p, i) => (i !== pi ? p : v
            ? { ...p, stages: p.stages.filter((s) => s.key !== stage.key).map((s) => ({ ...s, after: (s.after ?? []).filter((a) => a !== stage.key) })), gap_stages: [...(p.gap_stages ?? []), st] }
            : { ...p, gap_stages: (p.gap_stages ?? []).filter((s) => s.key !== stage.key), stages: [...p.stages, st] })) });
    };

    return (
        <div>
            <div className="flex items-start gap-3 px-4 pt-4 pb-3">
                <span className={cn('mt-1.5 size-3 rounded-full', tc(team?.color).dot)} />
                <div className="min-w-0 flex-1">
                    <p className="text-xs text-slate-500">Tahap di fase {pi + 1}: {phase.name}</p>
                    <p className="truncate font-semibold text-slate-900">{stage.name || 'Tahap baru'}</p>
                    <p className="text-[11px] text-slate-400">Kunci: {stage.key}</p>
                </div>
            </div>
            <fieldset disabled={readOnly}>
                <PanelSection title="Siapa mengerjakan">
                    <Field label="Nama tahap"><Input value={stage.name} onChange={(e) => set({ name: e.target.value })} /></Field>
                    <Field label="Tim / sub-tim">
                        <Select value={stage.team} onChange={(e) => set({ team: e.target.value, package: '' })}>
                            <option value="">Pilih tim</option>
                            {teams.filter((t) => !t.parent).map((t) => (
                                <optgroup key={t.code} label={t.name}>
                                    <option value={t.code}>{t.name}</option>
                                    {teams.filter((c) => c.parent === t.code).map((c) => <option key={c.code} value={c.code}>— {c.name}</option>)}
                                </optgroup>
                            ))}
                        </Select>
                    </Field>
                    {team && team.admins === 0 && <p className="text-xs font-medium text-rose-600">Tim ini belum punya admin aktif.</p>}
                    <Field label="Paket layanan">
                        <Select value={stage.package} onChange={(e) => set({ package: e.target.value })} disabled={!team}>
                            <option value="">Pilih paket</option>
                            {team?.packages.map((p) => <option key={p.code} value={p.code}>{p.name}</option>)}
                        </Select>
                    </Field>
                    {pkg && (
                        <div className="rounded-lg bg-slate-50 p-3 text-xs text-slate-600 ring-1 ring-slate-100">
                            {pkg.description && <p className="mb-2">{pkg.description}</p>}
                            <p className="font-medium text-slate-700">{pkg.items} item pilihan OPD, {pkg.cards.length} kartu</p>
                            <ul className="mt-1 space-y-0.5">
                                {pkg.cards.map((c, i) => <li key={i}>{c.title} <span className="text-slate-400">({showWhenLabel[c.show_when].toLowerCase()})</span></li>)}
                            </ul>
                        </div>
                    )}
                </PanelSection>
                <StageTiming phase={phase} stage={stage} isGap={isGap} canGap={pi < def.phases.length - 1} onSet={set} onToggleGap={toggleGap} />
                <PanelSection title="Wajib atau opsional">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-sm text-slate-700">Tahap opsional</span>
                        <Switch checked={!!stage.optional} onCheckedChange={(v) => set({ optional: v })} label="Opsional" />
                    </div>
                    {stage.optional && (
                        <Field label="Kapan tahap ini dipilih" hint={isGap ? 'Masa jeda opsional berjalan bila ada item yang disetujui.' : 'Dibaca Tim Verifikasi saat klasifikasi.'}>
                            <Textarea rows={2} value={stage.optional_hint ?? ''} onChange={(e) => set({ optional_hint: e.target.value })} />
                        </Field>
                    )}
                    {stage.optional && !isGap && flowFeature('opsional_ikut_isian') && (
                        <Field label="Mengikuti jawaban OPD" hint="Pilihan awal klasifikasi mengikuti isian ya/tidak di kartu layanan; Tim Verifikasi tetap bisa mengubah.">
                            <Select value={stage.optional_field ?? ''} onChange={(e) => set({ optional_field: e.target.value || null })}>
                                <option value="">Tidak dikaitkan</option>
                                {def.phases.slice(0, pi + 1).flatMap((p) => (p.service_cards ?? []).flatMap((c) => c.components.filter((x) => x.type === 'toggle')
                                    .map((x) => <option key={`${c.key}.${x.key}`} value={`${c.key}.${x.key}`}>{c.title}: {x.label}</option>)))}
                            </Select>
                        </Field>
                    )}
                </PanelSection>
                {!readOnly && (
                    <div className="flex justify-between border-t border-slate-100 px-4 py-3">
                        <Button variant="ghost" size="sm" onClick={() => onSelect({ type: 'phase', key: phase.key })}>Pengaturan fase</Button>
                        <Button variant="ghost" size="sm" className="text-rose-600 hover:bg-rose-50 hover:text-rose-700" onClick={onDelete}><Trash2 /> Hapus tahap</Button>
                    </div>
                )}
            </fieldset>
        </div>
    );
}
