import { Sparkles, Trash2 } from 'lucide-react';
import { PanelHeader, PanelSection } from '@/components/builder/PanelSection';
import { slug, type TemplateDef } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Textarea } from '@/components/ui/form';
import type { TeamInfo } from '@/lib/flow';
import { FormEditor } from './FormEditor';
import { ResultSettings } from './ResultSettings';
import { boxTitle, type Analysis, type Flow, type FlowBox, type FormDef, type Unasked } from './types';

/**
 * Panel kotak OPD: data yang dibutuhkan tim tetapi belum ditanyakan, formulir ringkas, dan pengaturan lanjutan.
 * Warisan lama (kartu otomatis paket & item) dilipat di Lanjutan agar tampilan tetap tenang.
 */
export function OpdBoxPanel({ box, flow, analysis, teams, templates, inventoryStatuses, readOnly, onChange, onRemove }: {
    box: FlowBox; flow: Flow; analysis: Analysis; teams: TeamInfo[]; templates: TemplateDef[]; inventoryStatuses: string[];
    readOnly: boolean; onChange: (patch: Partial<FlowBox>) => void; onRemove?: () => void;
}) {
    const segment = analysis.segments.find((s) => s.source === box.id);
    const boxes = (segment?.teams ?? []).map((id) => flow.nodes.find((b) => b.id === id)).filter((b): b is FlowBox => !!b);
    const tasks = boxes.map((b) => ({ team: teams.find((t) => t.code === b.team), pkg: teams.find((t) => t.code === b.team)?.packages.find((p) => p.code === b.package) }));
    // Item milik bagian lain tetap tampil bila sudah ditawarkan di sini (mis. ditanyakan sekarang, dikerjakan di bagian berikutnya).
    const elsewhere = flow.nodes.flatMap((b) => teams.find((t) => t.code === b.team)?.packages.find((p) => p.code === b.package)?.item_list ?? []).filter((i) => box.items?.includes(i.id));
    const items = [...tasks.flatMap((t) => t.pkg?.item_list ?? []), ...elsewhere].filter((i, n, all) => all.findIndex((x) => x.id === i.id) === n);
    const autoForms = tasks.flatMap((t) => (t.pkg?.cards ?? []).filter((c) => c.show_when === 'submission' || c.show_when === 'stage_start').map((c) => `${c.title} (${t.team?.name})`));
    const chosenTeams = flow.nodes.filter((b) => b.kind === 'team').map((b) => ({ code: b.team!, name: teams.find((t) => t.code === b.team)?.name ?? b.team! }))
        .filter((t, n, all) => all.findIndex((x) => x.code === t.code) === n);
    const form: FormDef = box.form ?? { components: [] };
    const later: FormDef = box.later ?? { components: [] };
    const teamName = (code: string) => teams.find((t) => t.code === code)?.name ?? code;

    const guessType = (label: string) => (/\b(surat|dokumen|berkas|laporan|lampiran|pdf)\b/i.test(label) ? 'upload' as const : /\b(tanggal|jadwal)\b/i.test(label) ? 'date' as const : /\b(tautan|link|url)\b/i.test(label) ? 'url' as const : 'text' as const);

    const askMany = (list: Unasked[], where: 'form' | 'later') => {
        const target = where === 'form' ? form : later;
        const taken = [...form.components, ...later.components].map((c) => c.key);
        const added = list.map((u) => {
            let key = slug(u.label) || 'isian';
            for (let n = 2; taken.includes(key); n++) key = `${slug(u.label)}_${n}`;
            taken.push(key);
            return { key, type: guessType(u.label), label: u.label, required: true, need: u.need };
        });
        onChange({ [where]: { ...target, components: [...target.components, ...added] } });
    };
    const unasked = analysis.unasked[box.id] ?? [];
    const canAuto = box.kind === 'opd' && (box.auto || analysis.opd_roles?.[box.id] !== 'branch');

    return (
        <>
            <PanelHeader context="Kotak OPD" title={boxTitle(box)} />
            {canAuto && (
                <PanelSection title="Sesudah hasil sebelumnya dikirim">
                    <fieldset disabled={readOnly}>
                        <Checkbox label="Langsung lanjut tanpa menunggu OPD" description="OPD tetap menerima hasil sampai di sini, lalu tim berikutnya langsung bekerja. Tidak ada formulir yang diisi." checked={!!box.auto} onChange={(v) => onChange({ auto: v || undefined })} />
                    </fieldset>
                </PanelSection>
            )}
            {!!unasked.length && (
                <PanelSection title="Dibutuhkan tim, belum ditanyakan">
                    <p className="text-xs text-amber-800">Tidak menahan terbit: bila dibiarkan, otomatis ditanyakan saat tim mulai.</p>
                    {!readOnly && unasked.length > 1 && (
                        <Button size="sm" variant="secondary" onClick={() => askMany(unasked, 'form')}><Sparkles className="size-3.5" /> Masukkan semua ke formulir</Button>
                    )}
                    {unasked.map((u) => (
                        <div key={u.need} className="rounded-lg bg-amber-50 p-2.5 ring-1 ring-amber-200">
                            <p className="text-sm font-medium text-slate-900">{u.label}</p>
                            <p className="text-xs text-slate-600">Untuk {u.teams.map(teamName).join(', ')}</p>
                            {!readOnly && (
                                <div className="mt-2 flex flex-wrap gap-2">
                                    <Button size="sm" variant="secondary" onClick={() => askMany([u], 'form')}>Tanya saat pengajuan</Button>
                                    <Button size="sm" variant="primary" onClick={() => askMany([u], 'later')}>Tanya saat tim mulai</Button>
                                </div>
                            )}
                        </div>
                    ))}
                </PanelSection>
            )}
            {!box.auto && <PanelSection title={box.kind === 'start' ? 'Formulir pengajuan' : 'Formulir saat OPD melanjutkan'}>
                <FormEditor form={form} templates={templates} teams={chosenTeams} checkable={!!segment?.checked} taken={later.components.map((c) => c.key)} readOnly={readOnly} onChange={(f) => onChange({ form: f })} />
            </PanelSection>}
            {!!later.components.length && (
                <PanelSection title="Ditanyakan saat tim mulai">
                    <FormEditor form={later} templates={templates} teams={chosenTeams} checkable={false} taken={form.components.map((c) => c.key)} readOnly={readOnly} onChange={(f) => onChange({ later: f })} />
                </PanelSection>
            )}
            <details className="border-t border-slate-100 px-4 py-3">
                <summary className="cursor-pointer text-sm font-medium text-brand-700">Lanjutan</summary>
                <fieldset disabled={readOnly} className="mt-3 space-y-3">
                    <Field label="Nama bagian sesudah kotak ini" hint="Tampil di perjalanan permohonan"><Input value={box.phase_name ?? ''} placeholder={box.kind === 'start' ? 'Pengajuan' : box.title || 'Lanjutan'} onChange={(e) => onChange({ phase_name: e.target.value || undefined })} /></Field>
                    {box.kind === 'opd' && !box.auto && (
                        <>
                            <Field label="Judul ajakan ke OPD"><Input value={box.title ?? ''} placeholder="Lanjutkan permohonan" onChange={(e) => onChange({ title: e.target.value })} /></Field>
                            <Field label="Penjelasan"><Textarea rows={2} value={box.description ?? ''} onChange={(e) => onChange({ description: e.target.value })} /></Field>
                            <Field label="Batas waktu OPD (hari)"><Input type="number" min={1} value={box.wait?.deadline_days ?? ''} onChange={(e) => onChange({ wait: e.target.value ? { ...box.wait, deadline_days: Number(e.target.value) } : undefined })} /></Field>
                        </>
                    )}
                    {box.kind === 'opd' && <ResultSettings box={box} inventoryStatuses={inventoryStatuses} onChange={onChange} />}
                    {!!autoForms.length && (
                        <div className="space-y-1">
                            <p className="text-xs font-semibold text-slate-600">Formulir dari tugas tim (muncul sendiri)</p>
                            <ul className="list-disc pl-4 text-xs text-slate-600">{autoForms.map((f) => <li key={f}>{f}</li>)}</ul>
                        </div>
                    )}
                    {!!items.length && (
                        <div className="space-y-1.5">
                            <p className="text-xs font-semibold text-slate-600">Item pilihan OPD</p>
                            {items.map((i) => {
                                const chosen = box.items ?? items.map((x) => x.id);
                                return <Checkbox key={i.id} label={i.name} checked={chosen.includes(i.id)} onChange={(v) => onChange({ items: v ? [...chosen, i.id] : chosen.filter((x) => x !== i.id) })} />;
                            })}
                        </div>
                    )}
                </fieldset>
            </details>
            {!readOnly && box.kind === 'opd' && onRemove && (
                <div className="border-t border-slate-100 px-4 py-3">
                    <Button variant="ghost" size="sm" className="text-rose-700 hover:bg-rose-50" onClick={onRemove}><Trash2 className="size-3.5" /> Hapus kotak OPD</Button>
                </div>
            )}
        </>
    );
}
