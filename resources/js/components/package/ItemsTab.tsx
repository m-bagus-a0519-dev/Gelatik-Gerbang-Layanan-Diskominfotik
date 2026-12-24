import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { useCardOptions } from './card-options';
import { RequiredToggle } from './ComponentRow';
import { OptionsEditor } from './OptionsEditor';
import { patchAt, slug, type FieldDef, type ItemDef } from './types';

/** Tab "Item pilihan OPD": item yang bisa dipilih OPD saat mengajukan, beserta isian per item. */
export function ItemsTab({ items, onChange }: { items: ItemDef[]; onChange: (items: ItemDef[]) => void }) {
    const { catalogSources } = useCardOptions();
    const setItem = (i: number, patch: Partial<ItemDef>) => onChange(patchAt(items, i, patch));
    return (
        <div className="space-y-3">
            <p className="rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-900 ring-1 ring-sky-200">
                Item ini dipilih OPD di formulir pengajuan atau saat melanjutkan permohonan. Admin website menentukan di kotak OPD mana item ditawarkan (Penyusun layanan, langkah 4).
                Item dengan isian Katalog data memakai sumber katalog yang dipilih di samping nama item.
            </p>
            {items.map((it, i) => (
                <Card key={i} className="p-4">
                    <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px_auto]">
                        <Input value={it.name} placeholder="Nama item" onChange={(e) => setItem(i, { name: e.target.value })} />
                        <Select value={it.catalog_source ?? ''} aria-label="Sumber daftar katalog" onChange={(e) => setItem(i, { catalog_source: e.target.value || null })}>
                            <option value="">Tanpa daftar katalog</option>
                            {Object.entries(catalogSources).map(([k, v]) => <option key={k} value={k}>Katalog: {v}</option>)}
                        </Select>
                        <Button variant="ghost" size="icon" onClick={() => onChange(items.filter((_, n) => n !== i))} aria-label="Hapus item"><Trash2 /></Button>
                    </div>
                    <Input className="mt-2" value={it.description ?? ''} placeholder="Penjelasan singkat" onChange={(e) => setItem(i, { description: e.target.value })} />
                    <FieldList fields={it.fields} onChange={(fields) => setItem(i, { fields })} />
                </Card>
            ))}
            <Button variant="secondary" onClick={() => onChange([...items, { name: 'Item baru', fields: [] }])}><Plus /> Item</Button>
        </div>
    );
}

function FieldList({ fields, onChange }: { fields: FieldDef[]; onChange: (f: FieldDef[]) => void }) {
    const set = (k: number, patch: Partial<FieldDef>) => onChange(patchAt(fields, k, patch));
    return (
        <div className="mt-3 space-y-2">
            {fields.map((f, k) => (
                <div key={k} className="rounded-lg bg-slate-50 p-2.5 ring-1 ring-slate-200">
                <div className="grid gap-2 sm:grid-cols-[170px_minmax(0,1fr)_auto]">
                    <Select value={f.type} onChange={(e) => set(k, { type: e.target.value as FieldDef['type'] })}>
                        <option value="text">Isian singkat</option><option value="textarea">Isian panjang</option><option value="select">Pilihan</option><option value="catalog">Katalog (sumber dari item)</option>
                    </Select>
                    <Input value={f.label} onChange={(e) => set(k, { label: e.target.value, key: f.key || slug(e.target.value) })} />
                    <div className="flex items-center gap-1">
                        <RequiredToggle checked={!!f.required} onChange={(v) => set(k, { required: v })} />
                        <Button variant="ghost" size="icon" onClick={() => onChange(fields.filter((_, m) => m !== k))} aria-label="Hapus isian"><Trash2 /></Button>
                    </div>
                </div>
                {f.type === 'select' && <OptionsEditor options={f.options ?? []} onChange={(options) => set(k, { options })} />}
                </div>
            ))}
            <Button variant="ghost" size="sm" onClick={() => onChange([...fields, { key: `isian_${fields.length + 1}`, label: 'Isian baru', type: 'text' }])}><Plus /> Isian</Button>
        </div>
    );
}
