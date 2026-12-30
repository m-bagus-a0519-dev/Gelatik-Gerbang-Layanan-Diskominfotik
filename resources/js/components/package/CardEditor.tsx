import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import { componentLabel, showWhenLabel } from '@/lib/utils';
import type { CardComponent, ComponentType } from '@/types';
import { cardWarnings } from './card-warnings';
import { ComponentRow } from './ComponentRow';
import { move, patchAt, type CardDef, type TemplateDef } from './types';

/** Formulir satu kartu: judul, jenis, kapan tampil, penjelasan, dan daftar komponennya. */
export function CardEditor({ card, templates, onChange, onRemove }: { card: CardDef; templates: TemplateDef[]; onChange: (patch: Partial<CardDef>) => void; onRemove: () => void }) {
    const setComponents = (components: CardComponent[]) => onChange({ components });
    const add = (t: ComponentType) => setComponents([...card.components, {
        key: `${t}_${card.components.length + 1}`, type: t, label: componentLabel[t], required: false, options: t === 'choice' || t === 'multi' ? ['Pilihan 1', 'Pilihan 2'] : undefined,
        ...(t === 'table' ? { columns: [{ key: 'nama', label: 'Nama', type: 'text' as const }, { key: 'keterangan', label: 'Keterangan', type: 'text' as const }] } : {}),
    }]);
    return (
        <Card className="p-5">
            <div className="grid gap-4 xl:grid-cols-2">
                <Field label="Judul formulir" className="xl:col-span-2"><Input value={card.title} onChange={(e) => onChange({ title: e.target.value })} /></Field>
                <Field label="Jenis">
                    <Select value={card.kind} onChange={(e) => onChange({ kind: e.target.value as CardDef['kind'] })}>
                        <option value="request">Permintaan: OPD mengisi</option>
                        <option value="info">Informasi: kabar dari tim</option>
                    </Select>
                </Field>
                <Field label="Kapan tampil">
                    <Select value={card.show_when} onChange={(e) => onChange({ show_when: e.target.value })}>
                        {Object.entries(showWhenLabel).filter(([k]) => k !== 'stage_start' || card.kind === 'info' || card.show_when === k).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </Select>
                </Field>
                <Field label="Penjelasan untuk OPD" className="xl:col-span-2"><Textarea rows={2} value={card.description ?? ''} onChange={(e) => onChange({ description: e.target.value })} /></Field>
            </div>
            {cardWarnings(card).map((w) => (
                <p key={w} className="mt-3 flex gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200"><AlertTriangle className="size-3.5 shrink-0" /> {w}</p>
            ))}
            <p className="mt-6 mb-2 text-sm font-semibold text-slate-800">Komponen</p>
            <div className="space-y-2">
                {card.components.map((c, k) => (
                    <ComponentRow key={k} c={c} templates={templates} siblings={card.components}
                        onChange={(patch) => setComponents(patchAt(card.components, k, patch))}
                        onMove={(d) => setComponents(move(card.components, k, d))}
                        onRemove={() => setComponents(card.components.filter((_, n) => n !== k))} />
                ))}
                <div className="flex flex-wrap gap-2 pt-1">
                    {(Object.keys(componentLabel) as ComponentType[]).map((t) => <Button key={t} size="sm" variant="ghost" onClick={() => add(t)}><Plus /> {componentLabel[t]}</Button>)}
                </div>
            </div>
            <div className="mt-5 flex justify-end border-t border-slate-100 pt-3">
                <Button variant="ghost" size="sm" className="text-rose-600 hover:bg-rose-50" onClick={onRemove}><Trash2 /> Hapus formulir</Button>
            </div>
        </Card>
    );
}
