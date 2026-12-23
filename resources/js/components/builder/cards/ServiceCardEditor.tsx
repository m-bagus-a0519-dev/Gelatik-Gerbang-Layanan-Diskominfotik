import { ArrowDown, ArrowUp, ChevronDown, Lock, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ComponentRow } from '@/components/package/ComponentRow';
import { move, patchAt, type TemplateDef } from '@/components/package/types';
import { Button } from '@/components/ui/button';
import { Field, Input, Textarea } from '@/components/ui/form';
import { componentLabel } from '@/lib/utils';
import type { CardComponent, ComponentType, ServiceCardDef } from '@/types';
import { ServiceComponentExtra } from './ServiceComponentExtra';

/**
 * Satu kartu layanan: judul, penjelasan untuk OPD, dan isiannya (dengan penerima, periksa, rahasia per isian).
 * Tertutup berupa ringkasan satu baris agar halaman tidak memanjang; dibuka untuk menyunting.
 */
export function ServiceCardEditor({ card, teams, templates, readOnly, onChange, onMove, onRemove, defaultOpen = false }: {
    card: ServiceCardDef; teams: { code: string; name: string }[]; templates: TemplateDef[]; readOnly: boolean;
    onChange: (patch: Partial<ServiceCardDef>) => void; onMove: (d: number) => void; onRemove: () => void; defaultOpen?: boolean;
}) {
    const [open, setOpen] = useState(defaultOpen);
    const inputs = card.components.filter((c) => c.type !== 'heading' && c.type !== 'info');
    if (!open) {
        const names = Object.fromEntries(teams.map((t) => [t.code, t.name.replace(/^(Tim|Sub Tim) /, '')]));
        const to = [...new Set(inputs.flatMap((c) => c.recipients ?? []))].map((c) => names[c] ?? c);
        return (
            <button type="button" onClick={() => setOpen(true)} className="flex w-full items-center gap-3 rounded-xl bg-white px-4 py-3 text-left ring-1 ring-slate-200 hover:ring-brand-300">
                <div className="min-w-0 flex-1">
                    <p className="font-semibold text-slate-900">{card.title || 'Tanpa judul'}</p>
                    <p className="truncate text-xs text-slate-500">
                        {inputs.length} isian{inputs.some((c) => c.required) ? `, ${inputs.filter((c) => c.required).length} wajib` : ''}
                        {to.length ? ` · ke ${to.join(', ')}` : ' · hanya Tim Verifikasi'}
                    </p>
                </div>
                {inputs.some((c) => c.verify) && <ShieldCheck className="size-4 text-amber-600" aria-label="Ada isian diperiksa" />}
                {inputs.some((c) => c.secret) && <Lock className="size-4 text-slate-500" aria-label="Ada isian rahasia" />}
                <ChevronDown className="size-4 text-slate-400" />
            </button>
        );
    }
    const set = (components: CardComponent[]) => onChange({ components });
    const add = (t: ComponentType) => {
        let n = card.components.length + 1;
        while (card.components.some((c) => c.key === `${t}_${n}`)) n++;
        set([...card.components, { key: `${t}_${n}`, type: t, label: componentLabel[t], required: false, options: t === 'choice' || t === 'multi' ? ['Pilihan 1', 'Pilihan 2'] : undefined,
        ...(t === 'table' ? { columns: [{ key: 'nama', label: 'Nama', type: 'text' as const }, { key: 'keterangan', label: 'Keterangan', type: 'text' as const }] } : {}) }]);
    };
    return (
        <fieldset disabled={readOnly} className="rounded-xl bg-white p-4 ring-1 ring-slate-200">
            <div className="flex items-start gap-2">
                <Field label="Judul kartu" className="flex-1"><Input value={card.title} onChange={(e) => onChange({ title: e.target.value })} /></Field>
                <div className="mt-6 flex">
                    <Button variant="ghost" size="icon" onClick={() => setOpen(false)} aria-label="Tutup kartu"><ChevronDown className="rotate-180" /></Button>
                    <Button variant="ghost" size="icon" onClick={() => onMove(-1)} aria-label="Kartu naik"><ArrowUp /></Button>
                    <Button variant="ghost" size="icon" onClick={() => onMove(1)} aria-label="Kartu turun"><ArrowDown /></Button>
                    <Button variant="ghost" size="icon" className="text-rose-600" onClick={onRemove} aria-label="Hapus kartu"><Trash2 /></Button>
                </div>
            </div>
            <Field label="Penjelasan untuk OPD" className="mt-3"><Textarea rows={2} value={card.description ?? ''} onChange={(e) => onChange({ description: e.target.value || null })} /></Field>
            <div className="mt-4 space-y-2">
                {card.components.map((c, k) => (
                    <ComponentRow key={k} c={c} templates={templates} siblings={card.components}
                        onChange={(patch) => set(patchAt(card.components, k, patch))}
                        onMove={(d) => set(move(card.components, k, d))}
                        onRemove={() => set(card.components.filter((_, n) => n !== k))}
                        extra={<ServiceComponentExtra c={c} teams={teams} onChange={(patch) => set(patchAt(card.components, k, patch))} />} />
                ))}
            </div>
            {!readOnly && (
                <div className="flex flex-wrap gap-1.5 pt-3">
                    {(Object.keys(componentLabel) as ComponentType[]).map((t) => <Button key={t} size="sm" variant="ghost" onClick={() => add(t)}><Plus /> {componentLabel[t]}</Button>)}
                </div>
            )}
        </fieldset>
    );
}
