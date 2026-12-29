import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import { componentLabel } from '@/lib/utils';
import type { CardComponent, ComponentType } from '@/types';
import { ComponentSettings } from './ComponentSettings';
import { slug, type TemplateDef } from './types';

/**
 * Satu baris komponen kartu (editor paket dan kartu layanan): jenis, label, wajib, urutan, bantuan untuk OPD, dan
 * pengaturan jenisnya. `extra` = pengaturan tambahan khusus kartu layanan (penerima, periksa, rahasia).
 */
export function ComponentRow({ c, templates, onChange, onMove, onRemove, extra, siblings = [] }: {
    c: CardComponent; templates: TemplateDef[]; onChange: (patch: Partial<CardComponent>) => void; onMove: (d: number) => void; onRemove: () => void;
    extra?: React.ReactNode; siblings?: CardComponent[];
}) {
    const display = c.type === 'heading' || c.type === 'info';
    return (
        <div className="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
            {/* Jenis dan tombol di baris atas, label selebar baris penuh di bawahnya agar tidak terjepit di layar sempit. */}
            <div className="flex flex-wrap items-center gap-2">
                <Select className="w-auto min-w-44 flex-1 sm:flex-none" aria-label="Jenis komponen" value={c.type} onChange={(e) => onChange({ type: e.target.value as ComponentType })}>
                    {Object.entries(componentLabel).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                </Select>
                <div className="ml-auto flex items-center gap-1">
                    {!display && <RequiredToggle checked={!!c.required} onChange={(v) => onChange({ required: v })} />}
                    <Button variant="ghost" size="icon" onClick={() => onMove(-1)} aria-label="Naik"><ArrowUp /></Button>
                    <Button variant="ghost" size="icon" onClick={() => onMove(1)} aria-label="Turun"><ArrowDown /></Button>
                    <Button variant="ghost" size="icon" onClick={onRemove} aria-label="Hapus"><Trash2 /></Button>
                </div>
            </div>
            {c.type === 'info' ? (
                <Textarea className="mt-2" rows={2} value={c.label ?? ''} placeholder="Teks info untuk OPD" aria-label="Teks info"
                    onChange={(e) => onChange({ label: e.target.value, key: c.key || 'info' })} />
            ) : (
                <Field className="mt-2" label={display ? 'Judul bagian' : 'Pertanyaan untuk OPD'} required={!display}>
                    <Input value={c.label ?? ''} placeholder={display ? 'mis. Data kegiatan' : 'mis. Nama kegiatan'} autoFocus={!c.label}
                        onChange={(e) => onChange({ label: e.target.value, key: c.key || slug(e.target.value) })} />
                </Field>
            )}
            {!display && (
                <Input className="mt-2" value={c.hint ?? ''} placeholder="Bantuan untuk OPD (opsional, tampil kecil di bawah kolom)"
                    onChange={(e) => onChange({ hint: e.target.value || null })} />
            )}
            <ComponentSettings c={c} templates={templates} onChange={onChange} siblings={siblings} extra={extra} />
        </div>
    );
}

/** Kotak centang kecil "Wajib" untuk baris komponen/isian. */
export function RequiredToggle({ checked, onChange }: { checked: boolean; onChange: (v: boolean) => void }) {
    return (
        <label className="flex items-center gap-1.5 px-1 text-xs text-slate-600">
            <input type="checkbox" className="accent-brand-800" checked={checked} onChange={(e) => onChange(e.target.checked)} /> Wajib
        </label>
    );
}
