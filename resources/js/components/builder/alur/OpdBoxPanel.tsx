import { Trash2 } from 'lucide-react';
import { PanelHeader, PanelSection } from '@/components/builder/PanelSection';
import type { TemplateDef } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Textarea } from '@/components/ui/form';
import type { TeamInfo } from '@/lib/flow';
import { FormEditor } from './FormEditor';
import { ResultSettings } from './ResultSettings';
import { TeamTexts } from './TeamTexts';
import { setNewPhase } from './insert-box';
import { boxTitle, type Analysis, type Flow, type FlowBox, type FormDef } from './types';

/**
 * Panel kotak OPD: tulisan permintaan tiap tim, formulir ringkas, dan pengaturan lanjutan.
 * Warisan lama (kartu otomatis paket) dilipat di Lanjutan agar tampilan tetap tenang.
 */
export function OpdBoxPanel({ box, flow, analysis, teams, verTeam, templates, inventoryStatuses, readOnly, onChange, onFlow, onRemove }: {
    box: FlowBox; flow: Flow; analysis: Analysis; teams: TeamInfo[]; verTeam?: TeamInfo; templates: TemplateDef[]; inventoryStatuses: string[];
    readOnly: boolean; onChange: (patch: Partial<FlowBox>) => void; onFlow: (flow: Flow) => void; onRemove?: () => void;
}) {
    const segment = analysis.segments.find((s) => s.source === box.id);
    const boxes = (segment?.teams ?? []).map((id) => flow.nodes.find((b) => b.id === id)).filter((b): b is FlowBox => !!b);
    const tasks = boxes.map((b) => ({ team: teams.find((t) => t.code === b.team), pkg: teams.find((t) => t.code === b.team)?.packages.find((p) => p.code === b.package) }));
    // Item milik bagian lain tetap tampil bila sudah ditawarkan di sini (mis. ditanyakan sekarang, dikerjakan di bagian berikutnya).
    const elsewhere = flow.nodes.flatMap((b) => teams.find((t) => t.code === b.team)?.packages.find((p) => p.code === b.package)?.item_list ?? []).filter((i) => box.items?.includes(i.id));
    const items = [...tasks.flatMap((t) => t.pkg?.item_list ?? []), ...elsewhere].filter((i, n, all) => all.findIndex((x) => x.id === i.id) === n);
    const autoForms = tasks.flatMap((t) => (t.pkg?.cards ?? []).filter((c) => c.show_when === 'submission').map((c) => `${c.title} (${t.team?.name})`));
    const chosenTeams = flow.nodes.filter((b) => b.kind === 'team').map((b) => ({ code: b.team!, name: teams.find((t) => t.code === b.team)?.name ?? b.team! }))
        .filter((t, n, all) => all.findIndex((x) => x.code === t.code) === n);
    const form: FormDef = box.form ?? { components: [] };
    const later: FormDef = box.later ?? { components: [] };
    // Versi terbit lama belum menyimpan pilihannya; perannya dibaca dari hasil pemeriksaan server.
    const newPhase = box.kind === 'opd' && (!!box.new_phase || (readOnly && analysis.opd_roles?.[box.id] === 'gate'));

    return (
        <>
            <PanelHeader context="Kotak OPD" title={boxTitle(box)} />
            {newPhase && (
                <PanelSection title="Sesudah hasil sebelumnya dikirim">
                    <fieldset disabled={readOnly}>
                        <Checkbox label="Langsung lanjut tanpa menunggu OPD" description="OPD tetap menerima hasil sampai di sini, lalu tim berikutnya langsung bekerja. Tidak ada formulir yang diisi." checked={!!box.auto} onChange={(v) => onChange({ auto: v || undefined })} />
                    </fieldset>
                </PanelSection>
            )}
            {!box.auto && (
                <PanelSection title="Yang diminta tim">
                    <p className="text-xs text-slate-500">Baca, pasang pertanyaannya di formulir di bawah, lalu centang.</p>
                    <TeamTexts from={box.id} flow={flow} analysis={analysis} teams={teams} verTeam={verTeam} onChange={readOnly ? undefined : onFlow} />
                </PanelSection>
            )}
            {!box.auto && <PanelSection title={box.kind === 'start' ? 'Formulir pengajuan' : newPhase ? 'Formulir saat OPD melanjutkan' : 'Data yang diminta dari OPD'}>
                <FormEditor form={form} templates={templates} teams={chosenTeams} titleable={box.kind === 'start'} optionalFiles={!!flow.emergency && box.kind === 'start'} checkable={!!segment?.checked} taken={later.components.map((c) => c.key)} readOnly={readOnly} onChange={(f) => onChange({ form: f })} />
            </PanelSection>}
            {!box.auto && !!items.length && (
                <PanelSection title="Pilihan dari tugas tim">
                    <p className="text-xs text-slate-500">Centang agar OPD ditawari pilihan ini dan mengisi datanya sendiri. Jangan tanyakan hal yang sama di formulir di atas, supaya OPD tidak ditanya dua kali. Langkah timnya tetap berjalan walau OPD tidak memilih.</p>
                    <fieldset disabled={readOnly} className="mt-2 space-y-1.5">
                        {items.map((i) => {
                            const chosen = box.items ?? items.map((x) => x.id);
                            return <Checkbox key={i.id} label={i.name} description={i.asks?.length ? `OPD mengisi: ${i.asks.join(', ')}` : undefined} checked={chosen.includes(i.id)} onChange={(v) => onChange({ items: v ? [...chosen, i.id] : chosen.filter((x) => x !== i.id) })} />;
                        })}
                    </fieldset>
                </PanelSection>
            )}
            {!!later.components.length && (
                <PanelSection title="Ditanyakan saat tim mulai (versi lama)">
                    <FormEditor form={later} templates={templates} teams={chosenTeams} checkable={false} taken={form.components.map((c) => c.key)} readOnly={readOnly} onChange={(f) => onChange({ later: f })} />
                </PanelSection>
            )}
            <details className="border-t border-slate-100 px-4 py-3">
                <summary className="cursor-pointer text-sm font-medium text-brand-700">Lanjutan</summary>
                <fieldset disabled={readOnly} className="mt-3 space-y-3">
                    {box.kind === 'opd' && (
                        <Checkbox label="Kirim hasil dulu, lalu mulai bagian baru" checked={newPhase} onChange={(v) => onFlow(setNewPhase(flow, box.id, v))}
                            description="OPD menerima hasil sampai di sini, lalu bagian baru dimulai dari kotak ini. Tim Verifikasi dipasang otomatis tepat sebelum kotak ini. Matikan bila hanya perlu meminta data." />
                    )}
                    {(box.kind === 'start' || newPhase) && <Field label="Nama bagian sesudah kotak ini" hint="Tampil di perjalanan permohonan"><Input value={box.phase_name ?? ''} placeholder={box.kind === 'start' ? 'Pengajuan' : box.title || 'Lanjutan'} onChange={(e) => onChange({ phase_name: e.target.value || undefined })} /></Field>}
                    {box.kind === 'opd' && !box.auto && (
                        <>
                            <Field label="Judul ajakan ke OPD" hint={newPhase ? 'Menjadi judul formulirnya. Tombolnya selalu "Lanjutkan permohonan".' : undefined}><Input value={box.title ?? ''} placeholder={newPhase ? 'Lanjutkan permohonan' : 'Tunggu data OPD'} onChange={(e) => onChange({ title: e.target.value })} /></Field>
                            <Field label="Penjelasan"><Textarea rows={2} value={box.description ?? ''} onChange={(e) => onChange({ description: e.target.value })} /></Field>
                            <Field label="Batas waktu OPD (hari)"><Input type="number" min={1} value={box.wait?.deadline_days ?? ''} onChange={(e) => onChange({ wait: e.target.value ? { ...box.wait, deadline_days: Number(e.target.value) } : undefined })} /></Field>
                        </>
                    )}
                    {newPhase && <ResultSettings box={box} inventoryStatuses={inventoryStatuses} onChange={onChange} />}
                    {!!autoForms.length && (
                        <div className="space-y-1">
                            <p className="text-xs font-semibold text-slate-600">Formulir dari tugas tim (muncul sendiri)</p>
                            <ul className="list-disc pl-4 text-xs text-slate-600">{autoForms.map((f) => <li key={f}>{f}</li>)}</ul>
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
