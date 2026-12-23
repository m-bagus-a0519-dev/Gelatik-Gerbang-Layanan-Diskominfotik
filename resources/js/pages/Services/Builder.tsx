import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { BuilderToolbar } from '@/components/builder/BuilderToolbar';
import { ServiceCardsView } from '@/components/builder/cards/ServiceCardsView';
import { ColumnEditor, type Selection } from '@/components/builder/ColumnEditor';
import { DiagramEditor } from '@/components/builder/DiagramEditor';
import { IssueList } from '@/components/builder/IssueList';
import { PhasePanel } from '@/components/builder/PhasePanel';
import { PanelSection } from '@/components/builder/PanelSection';
import { ServiceChannels, type ChannelService } from '@/components/builder/ServiceChannels';
import { ServicePanel, type ServiceMeta } from '@/components/builder/ServicePanel';
import { StagePanel } from '@/components/builder/StagePanel';
import { TestRunDialog } from '@/components/builder/testrun/TestRunDialog';
import { useIssues } from '@/components/builder/useIssues';
import { CardOptionsContext, type CardOptions } from '@/components/package/card-options';
import type { TemplateDef } from '@/components/package/types';
import AppLayout from '@/layouts/AppLayout';
import { setFlowFeatures, uniqueKey, type TeamInfo } from '@/lib/flow';
import { blocking, type Issue } from '@/lib/flow-validate';
import type { CardComponent, Definition, Layout, SharedProps } from '@/types';

/** Penyusun layanan (admin website): mode kolom atau diagram, panel pengaturan, pemeriksaan, simpan/terbit versi. */

interface Props {
    service: ChannelService & { code: string; name: string; description?: string; category?: string; icon?: string; is_active: boolean; active_version_id?: number | null };
    version: { id: number; number: number; status: string; definition: Definition; layout: Layout | null; published_at?: string | null };
    versions: { id: number; number: number; status: string; published_at?: string | null }[];
    teams: TeamInfo[];
    verCards: { id: number; title: string; description?: string | null; components: CardComponent[] }[];
    inventoryStatuses: string[];
    issues: Issue[];
    cardOptions: CardOptions;
    templates: TemplateDef[];
    packageChanges: { code: string; name: string; used: number; current: number }[];
}

export default function Builder({ service, version, versions, teams, verCards, inventoryStatuses, cardOptions, templates, packageChanges = [], issues: initialIssues }: Props) {
    const { features } = usePage<SharedProps>().props;
    setFlowFeatures(features);
    // Penyederhanaan 15 Des: editor diagram adalah pusat penyusunan; kolom langkah hanya ringkasan baca-saja.
    const diagramOn = true;
    const readOnly = version.status !== 'draft';
    const [def, setDef] = useState<Definition>(version.definition);
    const [layout, setLayout] = useState<Layout | null>(version.layout);
    const [meta, setMeta] = useState<ServiceMeta>({ name: service.name, description: service.description, category: service.category, icon: service.icon });
    const [mode, setMode] = useState<'kolom' | 'diagram'>('diagram');
    // Tampilan: susunan alur (fase dan tahap) atau kartu layanan (isian yang diminta ke OPD per fase).
    const [view, setView] = useState<'alur' | 'kartu'>('alur');
    const [sel, setSel] = useState<Selection>({ type: 'service' });
    const [dirty, setDirty] = useState(false);
    const [preview, setPreview] = useState(false);

    useEffect(() => { setDef(version.definition); setLayout(version.layout); setDirty(false); }, [version.id, version.definition, version.layout]);
    useEffect(() => {
        const h = (e: BeforeUnloadEvent) => { if (dirty) e.preventDefault(); };
        window.addEventListener('beforeunload', h);
        return () => window.removeEventListener('beforeunload', h);
    }, [dirty]);

    const teamMap = useMemo(() => Object.fromEntries(teams.map((t) => [t.code, t])), [teams]);
    const { issues } = useIssues(`/penyusun/${service.id}/versi/${version.id}/periksa`, def, initialIssues);
    const change = (d: Definition) => { setDef(d); setDirty(true); };
    const changeLayout = (l: Layout) => { setLayout(l); setDirty(true); };

    const addStage = (phaseKey: string, col = 1) => {
        const pi = def.phases.findIndex((p) => p.key === phaseKey);
        const phase = def.phases[pi];
        const key = uniqueKey(def, 'tahap');
        const prevCol = col <= 0 ? ['@start'] : col === 1 ? ['ver'] : undefined;
        let after = prevCol;
        if (!after) {
            // kolom ≥ 2: tunggu semua tahap pada kolom sebelumnya (dihitung ulang oleh editor kolom)
            after = phase.stages.length ? [phase.stages[phase.stages.length - 1].key] : ['ver'];
        }
        change({ ...def, phases: def.phases.map((p, i) => (i === pi ? { ...p, stages: [...p.stages, { key, name: 'Tahap baru', team: '', package: '', after }] } : p)) });
        setSel({ type: 'stage', key });
    };
    const deleteStage = (key: string) => {
        change({ ...def, phases: def.phases.map((p) => ({
            ...p,
            stages: p.stages.filter((s) => s.key !== key).map((s) => { const a = (s.after ?? []).filter((x) => x !== key); return { ...s, after: a.length ? a : ['ver'] }; }),
            gap_stages: (p.gap_stages ?? []).filter((s) => s.key !== key),
        })) });
        setSel({ type: 'service' });
    };
    const addPhase = () => {
        const n = def.phases.length + 1;
        let key = `f${n}`;
        while (def.phases.some((p) => p.key === key)) key += 'b';
        change({ ...def, phases: [...def.phases, { key, name: `Fase ${n}`, opened_by: 'opd', opening_card: { title: 'Lanjutkan ke fase berikutnya' }, result_label: 'Hasil fase', stages: [], ...(def.phases.some((p) => p.items !== undefined) ? { items: [] } : {}) }] });
        setSel({ type: 'phase', key });
    };
    const deletePhase = (key: string) => {
        if (!confirm('Hapus fase ini beserta semua tahapnya?')) return;
        const phases = def.phases.filter((p) => p.key !== key);
        if (phases[0]) phases[0] = { ...phases[0], opened_by: 'submission' };
        change({ ...def, phases });
        setSel({ type: 'service' });
    };

    const base = `/penyusun/${service.id}/versi/${version.id}`;
    const save = (then?: () => void) =>
        router.put(base, { definition: def, layout, service: meta } as never, { preserveScroll: true, preserveState: true, onSuccess: () => { setDirty(false); then?.(); } });
    const publish = () => {
        if (!confirm(`Terbitkan versi ${version.number}? Permohonan baru akan memakai versi ini.`)) return;
        const go = () => router.post(`${base}/terbitkan`, {}, { preserveScroll: true });
        dirty ? save(go) : go();
    };
    const pickIssue = (i: Issue) => {
        if (i.card) { setView('kartu'); return; }
        if (i.stage && def.phases.some((p) => [...p.stages, ...(p.gap_stages ?? [])].some((s) => s.key === i.stage))) setSel({ type: 'stage', key: i.stage });
        else if (i.phase) setSel({ type: 'phase', key: i.phase });
    };

    return (
        <CardOptionsContext.Provider value={cardOptions}>
        <AppLayout title={`Penyusun: ${meta.name}`} active="penyusun" wide>
            <BuilderToolbar service={service} version={version} versions={versions} name={meta.name} dirty={dirty} readOnly={readOnly} issueCount={blocking(issues).length}
                view={view} onView={setView} mode={mode} onMode={setMode} diagramOn={diagramOn} onTestRun={() => setPreview(true)} onSave={() => save()} onPublish={publish} />

            {packageChanges.length > 0 && (
                <p className="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    Tugas tim berubah sejak versi ini terbit: {packageChanges.map((c) => `${c.name} (dipakai v${c.used}, terbaru v${c.current})`).join(', ')}.
                    Permohonan baru tetap memakai tugas tim versi lama sampai Anda membuat draf dan menerbitkannya.
                </p>
            )}
            <div className="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="min-w-0">
                    {view === 'kartu' ? (
                        <ServiceCardsView def={def} teams={teams} verCards={verCards} templates={templates} readOnly={readOnly} onChange={change} />
                    ) : mode === 'kolom' || !diagramOn ? (
                        <ColumnEditor def={def} teams={teamMap} issues={issues} selection={sel} onSelect={setSel} onChange={change} onAddStage={addStage} readOnly />
                    ) : (
                        <DiagramEditor def={def} layout={layout} teams={teamMap} issues={issues} selection={sel} onSelect={setSel} onChange={change} onLayout={changeLayout} readOnly={readOnly}
                            onAddStage={(k) => addStage(k)} />
                    )}
                    {view === 'alur' && mode === 'kolom' && (
                        <p className="mt-3 text-xs text-slate-500">Ringkasan baca-saja. Ubah alur di Editor diagram; klik kotak untuk membuka pengaturannya.</p>
                    )}
                </div>
                <aside className="space-y-4 lg:sticky lg:top-20 lg:self-start">
                    <div className="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200 shadow-soft">
                        <div className="flex items-center justify-between border-b border-slate-100 px-4 py-2.5 text-sm">
                            <span className="font-semibold text-slate-800">Pengaturan {sel.type === 'phase' ? 'bagian' : sel.type === 'stage' ? 'langkah' : 'layanan'}</span>
                            {sel.type !== 'service' && <button onClick={() => setSel({ type: 'service' })} className="text-xs font-medium text-brand-700 hover:underline">Pengaturan layanan</button>}
                        </div>
                        <div className="max-h-[calc(100vh-330px)] overflow-y-auto scrollbar-thin">
                            {sel.type === 'service' && <ServicePanel def={def} meta={meta} readOnly={readOnly} onChange={change} onMeta={(m) => { setMeta(m); setDirty(true); }} onAddPhase={addPhase} />}
                            {sel.type === 'service' && <PanelSection title="Jalur pengajuan"><ServiceChannels service={service} /></PanelSection>}
                            {sel.type === 'phase' && <PhasePanel def={def} phaseKey={sel.key} verCards={verCards} inventoryStatuses={inventoryStatuses} readOnly={readOnly} onChange={change} onAddStage={() => addStage(sel.key)} onDelete={() => deletePhase(sel.key)} />}
                            {sel.type === 'stage' && <StagePanel def={def} stageKey={sel.key} teams={teams} readOnly={readOnly} onChange={change} onDelete={() => deleteStage(sel.key)} onSelect={setSel} />}
                        </div>
                    </div>
                    <div className="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200 shadow-soft">
                        <p className="border-b border-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-800">Pemeriksaan sebelum terbit</p>
                        <IssueList issues={issues} onPick={pickIssue} />
                    </div>
                </aside>
            </div>

            {preview && <TestRunDialog def={def} layout={layout} teams={teams} open onClose={() => setPreview(false)} />}
        </AppLayout>
        </CardOptionsContext.Provider>
    );
}
