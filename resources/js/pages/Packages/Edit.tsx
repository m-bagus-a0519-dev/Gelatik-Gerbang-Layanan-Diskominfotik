import { router, usePage } from '@inertiajs/react';
import { Eye, Save } from 'lucide-react';
import { useState } from 'react';
import { CardOptionsContext, type CardOptions } from '@/components/package/card-options';
import { CardsTab } from '@/components/package/CardsTab';
import type { OtherCard } from '@/components/package/CopyCardDialog';
import { ItemsTab } from '@/components/package/ItemsTab';
import { MembersTab } from '@/components/package/MembersTab';
import { PartsSection } from '@/components/package/PartsSection';
import { RequestTextsPanel } from '@/components/package/RequestTextsPanel';
import { ResultsPanel } from '@/components/package/ResultsPanel';
import { TaskBox } from '@/components/package/TaskBox';
import { FlowPreview, OpdPreview } from '@/components/package/TaskPreview';
import { TemplatesTab } from '@/components/package/TemplatesTab';
import type { CardDef, ItemDef, MemberGroup, PartDef, TemplateDef, UsageRow, WorkResult } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { PageHeader, Tabs } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn, tc } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Editor tugas tim (detail permintaan, syarat, dan hasil kerja — docs/28 R0).
 * Tab lama (Formulir paket & Item pilihan) dibekukan di balik sakelar `editor_paket_lama` (bawaan nonaktif).
 */

interface Props {
    package: {
        id: number; code: string; name: string; description?: string | null; is_active: boolean; team: { id: number; name: string; color: string };
        items: ItemDef[]; cards: CardDef[]; version: number; outputs: WorkResult[]; request_detail?: string | null; requirements?: string | null; parts: PartDef[]; subteams: { id: number; name: string }[];
    };
    usage: UsageRow[];
    members: MemberGroup[];
    otherCards: OtherCard[];
    templates: TemplateDef[];
    usedIn: string[];
    canEdit: boolean;
    cardOptions: CardOptions;
}

export default function PackageEdit({ package: pkg, templates, usedIn, canEdit = true, cardOptions, otherCards, usage, members }: Props) {
    const { features } = usePage<SharedProps>().props;
    const legacyEditor = features.includes('editor_paket_lama');
    const [page, setPage] = useState<'tugas' | 'anggota'>('tugas');
    const [detail, setDetail] = useState<'kartu' | 'item' | 'template'>('kartu');
    const [name, setName] = useState(pkg.name);
    const [description, setDescription] = useState(pkg.description ?? '');
    const [active, setActive] = useState(pkg.is_active);
    const [detailText, setDetailText] = useState(pkg.request_detail ?? '');
    const [requirements, setRequirements] = useState(pkg.requirements ?? '');
    const [results, setResults] = useState<WorkResult[]>(pkg.outputs);
    const [parts, setParts] = useState<PartDef[]>(pkg.parts);
    const [items, setItems] = useState<ItemDef[]>(pkg.items);
    const [cards, setCards] = useState<CardDef[]>(pkg.cards);
    const [dirty, setDirty] = useState(false);
    const mark = <T,>(fn: (v: T) => void) => (v: T) => { fn(v); setDirty(true); };
    const setResultsAndParts = (r: WorkResult[]) => { setResults(r); setParts(parts.map((p) => ({ ...p, outputs: p.outputs.filter((k) => r.some((x) => x.key === k)) }))); setDirty(true); };
    const save = () => router.put(`/paket/${pkg.id}`, {
        name, description, is_active: active, items, cards, parts, request_detail: detailText, requirements,
        outputs: results.map(({ key, label, required, official }) => ({ key, label, required: !!required, official: !!official })),
    } as never, { preserveScroll: true, onSuccess: () => setDirty(false) });
    const readOnly = !canEdit;
    const ownTemplates = templates.filter((t) => t.own !== false);

    return (
        <CardOptionsContext.Provider value={cardOptions}>
        <AppLayout title={`Tugas tim: ${pkg.name}`} active="paket" wide>
            <PageHeader
                back={{ href: '/paket', label: 'Tugas tim' }}
                title={name}
                description={<span className="flex items-center gap-2"><span className={cn('size-2 rounded-full', tc(pkg.team.color).dot)} /> {pkg.team.name} · versi {pkg.version}{usedIn.length ? ` — dipakai di ${usedIn.join(', ')}` : ''}</span>}
                actions={canEdit ? <><span className={cn('self-center text-xs font-medium text-amber-700', !dirty && 'invisible')}>Belum disimpan</span><Button onClick={save} disabled={!dirty}><Save /> Simpan tugas</Button></> : undefined}
            />
            <div className="space-y-6">
                {readOnly && (
                    <p className="flex items-center gap-2 rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-700 ring-1 ring-slate-200">
                        <Eye className="size-4 shrink-0 text-slate-500" />
                        Hanya lihat. Tugas diubah oleh anggota {pkg.team.name} (atau admin website atas nama tim).
                    </p>
                )}
                {usedIn.length > 0 && !readOnly && <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Setiap simpanan menjadi versi baru. Layanan terbit tetap memakai versi saat terbit; perubahan berlaku setelah admin website menerbitkan versi layanan berikutnya.</p>}
                <Tabs value={page} onChange={setPage} items={[{ value: 'tugas', label: 'Tugas tim' }, { value: 'anggota', label: 'Anggota' }]} />
                {page === 'anggota' ? <MembersTab groups={members} canAssign={canEdit} /> : (
                    <>
                        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)_minmax(0,1fr)]">
                            <RequestTextsPanel detail={detailText} requirements={requirements} onDetail={mark(setDetailText)} onRequirements={mark(setRequirements)} readOnly={readOnly} />
                            <TaskBox name={name} description={description} active={active} readOnly={readOnly} onName={mark(setName)} onDescription={mark(setDescription)} onActive={mark(setActive)} />
                            <ResultsPanel results={results} onChange={setResultsAndParts} readOnly={readOnly} />
                        </div>
                        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                            <PartsSection parts={parts} results={results} subteams={pkg.subteams} onChange={mark(setParts)} readOnly={readOnly} />
                            <div className="space-y-4"><FlowPreview usage={usage} name={name} /><OpdPreview cards={cards} results={results} /></div>
                        </div>
                        {legacyEditor ? (
                            <details className="min-w-0 rounded-2xl bg-white p-4 ring-1 ring-slate-200">
                                <summary className="cursor-pointer text-sm font-semibold text-slate-800">
                                    Editor tugas lama <span className="font-normal text-slate-500">(Formulir: {cards.length} · Pilihan: {items.length} · Template: {ownTemplates.length})</span>
                                </summary>
                                <div className="mt-4">
                                    <Tabs value={detail} onChange={setDetail} items={[{ value: 'kartu', label: 'Formulir ke OPD', count: cards.length }, { value: 'item', label: 'Pilihan OPD', count: items.length }, { value: 'template', label: 'Template dokumen', count: ownTemplates.length }]} />
                                    <div className="mt-5">
                                        {detail === 'kartu' && <CardsTab cards={cards} onChange={mark(setCards)} templates={templates} team={pkg.team} otherCards={canEdit ? otherCards : []} readOnly={readOnly} />}
                                        {detail === 'item' && <fieldset disabled={readOnly}><ItemsTab items={items} onChange={mark(setItems)} /></fieldset>}
                                        {detail === 'template' && <TemplatesTab pkgId={pkg.id} templates={ownTemplates} readOnly={readOnly} />}
                                    </div>
                                </div>
                            </details>
                        ) : (
                            <details className="min-w-0 rounded-2xl bg-white p-4 ring-1 ring-slate-200">
                                <summary className="cursor-pointer text-sm font-semibold text-slate-800">
                                    Template dokumen tim <span className="font-normal text-slate-500">({ownTemplates.length})</span>
                                </summary>
                                <div className="mt-4">
                                    <TemplatesTab pkgId={pkg.id} templates={ownTemplates} readOnly={readOnly} />
                                </div>
                            </details>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
        </CardOptionsContext.Provider>
    );
}
