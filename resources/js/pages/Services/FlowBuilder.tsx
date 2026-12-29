import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, PlayCircle, Rocket, SlidersHorizontal } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { BuilderHeader } from '@/components/builder/alur/BuilderHeader';
import { FlowCanvas } from '@/components/builder/alur/FlowCanvas';
import { ServiceChannels, type ChannelService } from '@/components/builder/ServiceChannels';
import { insertBox, insertOnLine, removeBox } from '@/components/builder/alur/insert-box';
import { NameStep } from '@/components/builder/alur/NameStep';
import { OpdBoxPanel } from '@/components/builder/alur/OpdBoxPanel';
import { Palette } from '@/components/builder/alur/Palette';
import { ResultSettings } from '@/components/builder/alur/ResultSettings';
import { Stepper } from '@/components/builder/alur/Stepper';
import { TeamBoxPanel } from '@/components/builder/alur/TeamBoxPanel';
import { TeamStep } from '@/components/builder/alur/TeamStep';
import { TeamTexts } from '@/components/builder/alur/TeamTexts';
import { VerifBoxPanel } from '@/components/builder/alur/VerifBoxPanel';
import { nextId, patchBox, VERIF, type Analysis, type Flow, type FlowBox, type FlowDefinition, type FlowIssue, type FlowLine, type ServiceMeta } from '@/components/builder/alur/types';
import { useFlowCheck } from '@/components/builder/alur/useFlowCheck';
import { IssueList } from '@/components/builder/IssueList';
import { PanelHeader } from '@/components/builder/PanelSection';
import { TestRunDialog } from '@/components/builder/testrun/TestRunDialog';
import { CardOptionsContext, type CardOptions } from '@/components/package/card-options';
import type { TemplateDef } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout';
import { setFlowFeatures, type TeamInfo } from '@/lib/flow';
import { blocking } from '@/lib/flow-validate';
import type { SharedProps } from '@/types';

/** Penyusun layanan lima langkah (admin website): yang digambar = yang terjadi; server menerjemahkannya. */

interface Props {
    service: { id: number; name: string; description?: string; category?: string; icon?: string; active_version_id?: number | null } & ChannelService;
    version: { id: number; number: number; status: string; definition: FlowDefinition };
    versions: { id: number; number: number; status: string; published_at?: string | null }[];
    teams: TeamInfo[]; verTeam?: TeamInfo; inventoryStatuses: string[]; issues: FlowIssue[]; analysis: Analysis; canTest?: boolean; cardOptions: CardOptions; templates: TemplateDef[];
    categories?: string[];
    packageChanges: { code: string; name: string; used: number; current: number }[];
}

export default function FlowBuilder({ service, version, versions, teams, verTeam, inventoryStatuses, issues: initialIssues, analysis: initialAnalysis, canTest: initialCanTest, cardOptions, templates, packageChanges = [], categories = [] }: Props) {
    const { features } = usePage<SharedProps>().props;
    setFlowFeatures(features);
    const readOnly = version.status !== 'draft';
    const [flow, setFlow] = useState<Flow>(version.definition.flow);
    const [history, setHistory] = useState<Flow[]>([]);
    const [meta, setMeta] = useState<ServiceMeta>({ name: service.name, description: service.description, category: service.category, icon: service.icon });
    const [step, setStep] = useState(readOnly ? 3 : 1);
    const [selected, setSelected] = useState<string | null>(null);
    const [dirty, setDirty] = useState(false);
    const [testing, setTesting] = useState(false);
    const [confirmPublish, setConfirmPublish] = useState(false);
    const [confirmRemoveId, setConfirmRemoveId] = useState<string | null>(null);
    const base = `/penyusun/${service.id}/versi/${version.id}`;
    const { issues, analysis, definition, can_test, checking, failed } = useFlowCheck(`${base}/periksa`, flow, { issues: initialIssues, analysis: initialAnalysis, definition: version.definition, can_test: initialCanTest });

    useEffect(() => { setFlow(version.definition.flow); setHistory([]); setDirty(false); }, [version.id, version.definition]);
    useEffect(() => {
        const h = (e: BeforeUnloadEvent) => { if (dirty) e.preventDefault(); };
        window.addEventListener('beforeunload', h);
        return () => window.removeEventListener('beforeunload', h);
    }, [dirty]);

    const change = useCallback((next: Flow) => {
        setFlow((prev) => { setHistory((h) => [...h.slice(-19), prev]); return next; });
        setDirty(true);
    }, []);
    const undo = useCallback(() => {
        setHistory((h) => {
            if (!h.length) return h;
            const prev = h[h.length - 1];
            setFlow(prev);
            setDirty(true);
            return h.slice(0, -1);
        });
    }, []);

    useEffect(() => {
        if (readOnly) return;
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey) {
                const tag = (e.target as HTMLElement | null)?.tagName;
                if (tag === 'INPUT' || tag === 'TEXTAREA') return;
                e.preventDefault();
                undo();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [readOnly, undo]);

    const requestRemove = useCallback((id: string) => {
        const target = flow.nodes.find((b) => b.id === id);
        if (!target || target.kind === 'start' || target.kind === 'end') return;
        const hasContent = (target.form?.components.length ?? 0) > 0 || !!target.package;
        if (hasContent) { setConfirmRemoveId(id); return; }
        change(removeBox(flow, id));
        if (selected === id) setSelected(null);
    }, [flow, selected, change]);

    const addBox = (what: string, at?: { x: number; y: number } | FlowLine) => {
        const kind = what === VERIF ? 'verif' : what === '@opd' ? 'opd' : 'team';
        const id = nextId(flow, kind === 'verif' ? 'v' : kind === 'opd' ? 'o' : 't');
        const tasks = teams.find((t) => t.code === what)?.packages ?? [];
        const box: FlowBox = { id, kind, x: 0, y: 0, ...(kind === 'team' ? { team: what, package: tasks.length === 1 ? tasks[0].code : '' } : {}) };
        // Diseret = ditaruh bebas, garisnya ditarik sendiri; tombol + = tersambung di urutan terakhir atau di garis yang ditekan.
        change(!at ? insertBox(flow, box) : 'from' in at ? insertOnLine(flow, box, at) : { ...flow, nodes: [...flow.nodes, { ...box, ...at }] });
    };

    const save = (then?: () => void) =>
        router.put(base, { definition: { flow }, layout: null, service: meta } as never, {
            preserveScroll: true, preserveState: true, onSuccess: () => { setDirty(false); then?.(); },
            onError: (e) => toast.error(Object.values(e)[0] ?? 'Draf belum tersimpan.'),
        });
    const doPublish = () => {
        setConfirmPublish(false);
        const go = () => router.post(`${base}/terbitkan`, {}, { preserveScroll: true });
        dirty ? save(go) : go();
    };

    const box = flow.nodes.find((b) => b.id === selected);
    const patch = (p: Partial<FlowBox>) => box && change(patchBox(flow, box.id, p));
    const errors = blocking(issues).length;
    const warnings = issues.length - errors;
    const published = version.status === 'published' ? 'Sudah terbit' : readOnly ? 'Versi lama, sudah diganti versi yang lebih baru' : undefined;
    const canRunTest = (can_test ?? (definition.phases.length > 0 && errors === 0)) && definition.phases.length > 0;
    const startBox = flow.nodes.find((b) => b.kind === 'start');
    // Isian ya/tidak yang bisa menentukan langkah opsional (rujukan "kartu.isian" seperti yang dibaca mesin alur).
    const toggles = flow.nodes.filter((b) => (b.kind === 'start' || b.kind === 'opd') && !b.auto)
        .flatMap((b) => (b.form?.components ?? []).filter((c) => c.type === 'toggle').map((c) => ({ value: `${b.form?.key || `f_${b.id}`}.${c.key}`, label: c.label })));
    const notes = (flow.notes ?? []).filter((n) => flow.nodes.some((b) => b.id === n.node));
    const opdLabels = (startBox?.form?.components ?? []).filter((c) => !['heading', 'info', 'template'].includes(c.type)).map((c) => c.label).filter(Boolean);

    return (
        <CardOptionsContext.Provider value={cardOptions}>
        <AppLayout title={`Penyusun: ${meta.name}`} active="penyusun" wide>
            <BuilderHeader serviceId={service.id} version={version} versions={versions} name={meta.name} dirty={dirty} readOnly={readOnly} canDiscard={!!service.active_version_id} onSave={() => save()} />
            <div className="mb-4"><Stepper step={step} onStep={setStep} /></div>
            {notes.length > 0 && !readOnly && (
                <div className="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    <p className="font-semibold">Yang berbeda dari versi terbit, periksa sebelum menerbitkan:</p>
                    <ul className="mt-1 list-disc space-y-0.5 pl-5">{notes.map((n) => <li key={n.text}>{n.text}</li>)}</ul>
                </div>
            )}
            {packageChanges.length > 0 && (
                <p className="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                    Tugas tim berubah sejak versi ini terbit: {packageChanges.map((c) => c.name).join(', ')}. Formulir yang terbit tidak berubah sendiri; tekan Edit, periksa kotak OPD, lalu terbitkan.
                </p>
            )}

            {step === 1 && <NameStep meta={meta} emergency={!!flow.emergency} onEmergency={(v) => change({ ...flow, emergency: v || undefined })} readOnly={readOnly} onChange={(m) => { setMeta(m); setDirty(true); }} categories={categories} channels={<ServiceChannels service={service} />} />}
            {step === 2 && <TeamStep flow={flow} teams={teams} readOnly={readOnly} onChange={(codes) => change({ ...flow, teams: codes })} />}
            {(step === 3 || step === 4) && (
                <div className={step === 3 ? 'grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-[220px_minmax(0,1fr)]' : 'grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-[minmax(0,1fr)_380px]'}>
                    {step === 3 && (readOnly ? <div /> : <Palette chosen={flow.teams ?? [VERIF]} teams={teams} onAdd={addBox} />)}
                    <div className="min-w-0 space-y-2">
                        <FlowCanvas flow={flow} analysis={analysis} issues={issues} teams={teams} verTeam={verTeam} readOnly={readOnly} selected={selected} canUndo={history.length > 0} onUndo={undo} onChange={change} onSelect={setSelected} onDropBox={(what, x, y) => addBox(what, { x, y })} onInsertBox={addBox} onRequestRemove={requestRemove} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-xs text-slate-500">
                                {checking ? 'Memeriksa…' : failed ? 'Gagal memeriksa ke server. Coba simpan atau periksa koneksi.' : published ? `${published}.` : errors ? `${errors} hal perlu diperbaiki sebelum terbit (lihat langkah 5).` : warnings ? `Alur siap diterbitkan, ada ${warnings} peringatan (lihat langkah 5).` : 'Alur siap diterbitkan.'}
                            </p>
                            {step === 3 && selected && (
                                <Button size="sm" variant="secondary" onClick={() => setStep(4)}><SlidersHorizontal className="size-3.5" /> Atur isi kotak terpilih</Button>
                            )}
                        </div>
                    </div>
                    {step === 4 && (
                        <aside className="max-h-[640px] overflow-y-auto rounded-2xl bg-white ring-1 ring-slate-200 shadow-soft scrollbar-thin">
                            {!box && <p className="p-4 text-sm text-slate-500">Klik satu kotak di diagram untuk mengatur isinya.</p>}
                            {box?.kind === 'team' && <fieldset disabled={readOnly}><TeamBoxPanel toggles={toggles} box={box} team={teams.find((t) => t.code === box.team)} teams={teams} readOnly={readOnly} onChange={patch} onRemove={() => requestRemove(box.id)} /></fieldset>}
                            {(box?.kind === 'start' || box?.kind === 'opd') && (
                                <OpdBoxPanel box={box} flow={flow} analysis={analysis} teams={teams} verTeam={verTeam} templates={templates} inventoryStatuses={inventoryStatuses} readOnly={readOnly} onChange={patch} onRemove={box.kind === 'opd' ? () => requestRemove(box.id) : undefined} />
                            )}
                            {box?.kind === 'end' && (
                                <><PanelHeader context="Kotak OPD" title="OPD menerima hasil" />
                                <fieldset disabled={readOnly} className="space-y-3 px-4 pb-4"><ResultSettings box={box} inventoryStatuses={inventoryStatuses} onChange={patch} /></fieldset></>
                            )}
                            {box?.kind === 'verif' && analysis.roles[box.id] === 'team' && (
                                <fieldset disabled={readOnly}>
                                    <TeamBoxPanel toggles={toggles} box={{ ...box, team: box.team || 'VER' }} team={verTeam} teams={verTeam ? [...teams, verTeam] : teams} readOnly={readOnly} onChange={patch} onRemove={() => requestRemove(box.id)} />
                                </fieldset>
                            )}
                            {box?.kind === 'verif' && analysis.roles[box.id] !== 'team' && (
                                <VerifBoxPanel box={box} flow={flow} analysis={analysis} readOnly={readOnly} onChange={change} onOpen={setSelected} />
                            )}
                        </aside>
                    )}
                </div>
            )}
            {step === 5 && (
                <div className="grid max-w-5xl gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <div className="space-y-4">
                        <div className="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
                            {errors === 0 && (
                                <ul className="space-y-1.5 border-b border-slate-100 bg-emerald-50/40 px-4 py-3 text-xs text-emerald-800">
                                    <li className="flex items-center gap-2"><CheckCircle2 className="size-3.5 shrink-0" /> Semua kotak di alur sudah tersambung</li>
                                    <li className="flex items-center gap-2"><CheckCircle2 className="size-3.5 shrink-0" /> Setiap kotak tim sudah memiliki tugas</li>
                                    <li className="flex items-center gap-2"><CheckCircle2 className="size-3.5 shrink-0" /> Tim Verifikasi ada di awal dan di akhir</li>
                                    <li className="flex items-center gap-2"><CheckCircle2 className="size-3.5 shrink-0" /> Ada jalur dari OPD mengajukan sampai OPD menerima hasil</li>
                                </ul>
                            )}
                            <IssueList issues={issues} published={published} onPick={(i: FlowIssue) => { if (i.node) { setSelected(i.node); setStep(4); } else setStep(i.message.includes('anggota') ? 2 : 3); }} />
                        </div>
                    </div>
                    <div className="space-y-4 rounded-2xl bg-white p-5 ring-1 ring-slate-200">
                        <h3 className="text-sm font-semibold text-slate-900">Yang dilihat OPD</h3>
                        <p className="text-sm text-slate-600">
                            {opdLabels.length ? `Formulir pengajuan berisi: ${opdLabels.join(', ')}.` : 'OPD langsung mengajukan judul permohonan tanpa kolom tambahan di awal.'}
                        </p>
                        <h3 className="text-sm font-semibold text-slate-900">Yang diminta tim</h3>
                        <TeamTexts from="start" flow={flow} analysis={analysis} teams={teams} verTeam={verTeam} />
                        <div className="flex flex-wrap items-center gap-2 pt-1">
                            <Button variant="secondary" onClick={() => setTesting(true)} disabled={!canRunTest}><PlayCircle /> Uji jalan</Button>
                            {!readOnly && <Button variant="accent" onClick={() => setConfirmPublish(true)} disabled={checking || failed || errors > 0}><Rocket /> Terbitkan layanan</Button>}
                        </div>
                        <p className="text-xs text-slate-500">{readOnly ? 'Untuk mengubah layanan ini, tekan Edit di atas. Perubahan dibuat sebagai draf dan berlaku setelah diterbitkan.' : 'Setelah terbit, versi ini menjadi Aktif. Perubahan berikutnya dibuat sebagai draf baru.'}</p>
                    </div>
                </div>
            )}
            <div className="mt-4 flex items-center justify-between">
                {step > 1 ? <Button variant="secondary" onClick={() => setStep(step - 1)}>Kembali</Button> : <div />}
                {step < 5 && <Button variant="primary" onClick={() => { if (step === 1 && !meta.name.trim()) { toast.error('Isi nama layanan lebih dulu.'); return; } setStep(step + 1); }}>Lanjut</Button>}
            </div>

            {testing && <TestRunDialog def={definition} layout={null} teams={teams} open onClose={() => setTesting(false)} />}
            <Dialog open={confirmPublish} onOpenChange={setConfirmPublish} title={`Terbitkan versi ${version.number}?`}
                description="Permohonan baru akan memakai versi ini. Permohonan yang sedang berjalan tetap memakai versi sebelumnya."
                footer={<><Button variant="ghost" onClick={() => setConfirmPublish(false)}>Batal</Button><Button variant="accent" onClick={doPublish}><Rocket /> Terbitkan</Button></>}
            >
                <p className="text-sm text-slate-600">{warnings ? `Masih ada ${warnings} peringatan di daftar pemeriksaan. Anda tetap bisa menerbitkan.` : 'Pastikan alur dan formulir OPD sudah sesuai dengan kebutuhan layanan.'}</p>
            </Dialog>
            <Dialog open={!!confirmRemoveId} onOpenChange={(v) => !v && setConfirmRemoveId(null)} title="Hapus kotak ini?"
                description="Kotak ini sudah memiliki pengaturan tugas atau isian formulir."
                footer={<><Button variant="ghost" onClick={() => setConfirmRemoveId(null)}>Batal</Button><Button variant="danger" onClick={() => { if (confirmRemoveId) { change(removeBox(flow, confirmRemoveId)); if (selected === confirmRemoveId) setSelected(null); } setConfirmRemoveId(null); }}>Hapus kotak</Button></>}
            >
                <p className="text-sm text-slate-600">Isinya ikut terhapus. Kotak sebelum dan sesudahnya disambungkan lagi. Anda tetap bisa mengembalikannya lewat tombol Urungkan (Ctrl+Z).</p>
            </Dialog>
        </AppLayout>
        </CardOptionsContext.Provider>
    );
}
