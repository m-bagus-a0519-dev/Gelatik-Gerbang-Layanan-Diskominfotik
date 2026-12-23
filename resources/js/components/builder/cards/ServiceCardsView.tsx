import { Combine, EyeOff, Plus } from 'lucide-react';
import { useState } from 'react';
import { move, type TemplateDef } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { flowFeature, type PackageInfo, type TeamInfo } from '@/lib/flow';
import { covers, fieldsUpTo } from '@/lib/service-cards';
import { openedByLabel } from '@/lib/utils';
import type { CardComponent, Definition, PhaseDef, ServiceCardDef } from '@/types';
import { ItemOfferPicker } from './ItemOfferPicker';
import { MergeCardsDialog, type MergeSource } from './MergeCardsDialog';
import { ServiceCardEditor } from './ServiceCardEditor';

/**
 * Tampilan "Kartu layanan" di penyusun: per fase, kartu yang diminta ke OPD saat pengajuan atau saat membuka fase,
 * item kebutuhan yang ditawarkan, dan kartu paket yang tidak muncul lagi karena isiannya sudah tercakup.
 */
export function ServiceCardsView({ def, teams, verCards, templates, readOnly, onChange }: {
    def: Definition; teams: TeamInfo[]; verCards: { id: number; title: string; components: CardComponent[] }[];
    templates: TemplateDef[]; readOnly: boolean; onChange: (d: Definition) => void;
}) {
    const [merging, setMerging] = useState<string | null>(null);
    const [fresh, setFresh] = useState<string | null>(null); // kartu hasil gabungan langsung terbuka
    const teamBy = Object.fromEntries(teams.map((t) => [t.code, t]));
    const pkgBy = Object.fromEntries(teams.flatMap((t) => t.packages.map((p) => [p.code, p])));
    const allStages = def.phases.flatMap((p) => [...p.stages, ...(p.gap_stages ?? [])]);
    const recipients = [...new Set(allStages.map((s) => s.team))].filter((c) => teamBy[c]).map((c) => ({ code: c, name: teamBy[c].name }));
    const usedPackages = [...new Set(allStages.map((s) => s.package))].map((c) => pkgBy[c]).filter(Boolean) as PackageInfo[];
    const allKeys = def.phases.flatMap((p) => (p.service_cards ?? []).map((c) => c.key));

    const setPhase = (key: string, patch: Partial<PhaseDef>) => onChange({ ...def, phases: def.phases.map((p) => (p.key === key ? { ...p, ...patch } : p)) });
    const setCards = (p: PhaseDef, cards: ServiceCardDef[]) => setPhase(p.key, { service_cards: cards });
    const newCard = (p: PhaseDef) => {
        let key = 'kartu';
        for (let n = 1; allKeys.includes(key); n++) key = `kartu_${n}`;
        setCards(p, [...(p.service_cards ?? []), { key, title: p.stages.length && p.opened_by === 'submission' ? 'Surat permohonan' : 'Kartu layanan', components: [] }]);
    };
    const convertItems = () => onChange({ ...def, phases: def.phases.map((p, i) => ({ ...p, items: i === 0 ? usedPackages.flatMap((pk) => pk.item_list.map((x) => x.id)) : [] })) });
    const sources = (p: PhaseDef): MergeSource[] => [
        ...verCards.map((c) => ({ id: c.id, title: c.title, team: 'Tim Verifikasi', teamCode: null, components: c.components })),
        ...p.stages.flatMap((st) => (pkgBy[st.package]?.cards ?? [])
            .filter((c) => c.kind === 'request' && ['submission', 'stage_start'].includes(c.show_when))
            .map((c) => ({ id: c.id, title: c.title, team: `${teamBy[st.team]?.name ?? st.team} — ${st.name}`, teamCode: st.team, components: c.components }))),
    ].filter((s, i, a) => a.findIndex((x) => x.id === s.id) === i);

    return (
        <div className="space-y-5">
            <p className="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-100">
                Kartu layanan adalah isian yang diminta ke OPD, disusun sekali untuk seluruh layanan. Fase pertama tampil di formulir pengajuan
                (surat permohonan lebih dulu); fase yang dibuka OPD tampil sebelum kartu pembuka. Kartu paket tim yang isian wajibnya sudah
                tersedia lewat isian baku yang sama tidak dimunculkan lagi, dan timnya membaca isian dari sini.
            </p>
            {def.phases.map((p, i) => {
                const cards = p.service_cards ?? [];
                const fields = fieldsUpTo(def, p.key);
                const hidden = p.stages.flatMap((st) => (pkgBy[st.package]?.cards ?? [])
                    .filter((c) => ['submission', 'stage_start'].includes(c.show_when) && covers(fields, c.components)).map((c) => `${c.title} (${st.name})`));
                return (
                    <section key={p.key} className="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200">
                        <div className="mb-3 flex flex-wrap items-baseline gap-x-3">
                            <h3 className="font-semibold text-slate-900">Fase {i + 1}: {p.name}</h3>
                            <span className="text-xs text-slate-500">{openedByLabel[p.opened_by]}</span>
                        </div>
                        {p.opened_by === 'auto' ? (
                            <p className="mb-3 text-sm text-slate-500">Fase otomatis tidak meminta isian ke OPD. Letakkan kartunya di fase sebelumnya.</p>
                        ) : (
                            <div className="space-y-3">
                                {cards.map((c, k) => (
                                    <ServiceCardEditor key={c.key + k} card={c} defaultOpen={c.components.length === 0 || fresh === c.key} teams={recipients} templates={templates} readOnly={readOnly}
                                        onChange={(patch) => setCards(p, cards.map((x, n) => (n === k ? { ...x, ...patch } : x)))}
                                        onMove={(d) => setCards(p, move(cards, k, d))}
                                        onRemove={() => confirm(`Hapus kartu "${c.title}"?`) && setCards(p, cards.filter((_, n) => n !== k))} />
                                ))}
                                {!cards.length && <p className="text-sm text-slate-500">Belum ada kartu layanan di fase ini.</p>}
                                {!readOnly && (
                                    <div className="flex flex-wrap gap-2">
                                        <Button size="sm" variant="secondary" onClick={() => newCard(p)}><Plus /> Kartu layanan</Button>
                                        {flowFeature('gabungkan_kartu') && <Button size="sm" variant="ghost" onClick={() => setMerging(p.key)}><Combine /> Gabungkan kartu paket</Button>}
                                    </div>
                                )}
                            </div>
                        )}
                        {hidden.length > 0 && (
                            <p className="mt-3 flex gap-2 text-xs text-slate-600"><EyeOff className="mt-0.5 size-3.5 shrink-0" /> Tidak muncul lagi ke OPD: {hidden.join(', ')}.</p>
                        )}
                        <div className="mt-4 border-t border-slate-200 pt-3">
                            <p className="mb-2 text-sm font-semibold text-slate-800">Item kebutuhan yang ditawarkan</p>
                            <ItemOfferPicker def={def} phase={p} packages={usedPackages} readOnly={readOnly} onConvert={convertItems}
                                onChange={(items) => setPhase(p.key, { items })} />
                        </div>
                        {merging === p.key && (
                            <MergeCardsDialog sources={sources(p)} taken={allKeys} onClose={() => setMerging(null)}
                                onMerge={(card) => { setCards(p, [...cards, card]); setFresh(card.key); setMerging(null); }} />
                        )}
                    </section>
                );
            })}
        </div>
    );
}
