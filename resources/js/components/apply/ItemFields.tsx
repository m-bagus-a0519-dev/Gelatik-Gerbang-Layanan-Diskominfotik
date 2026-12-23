import { Trash2 } from 'lucide-react';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import type { CatalogEntry, Chosen, ItemDef } from './types';

/** Isian satu item yang dipilih OPD; jenis isian katalog memakai daftar Inventaris SPBE. */
export function ItemFields({ chosen, item, catalog, errors, onSet, onRemove }: {
    chosen: Chosen; item: ItemDef; catalog: CatalogEntry[]; errors: Record<string, string>; onSet: (key: string, v: string) => void; onRemove: () => void;
}) {
    const val = (k: string) => chosen.data[k] ?? '';
    return (
        <div className="rounded-xl bg-slate-50/70 p-4 ring-1 ring-slate-200">
            <div className="mb-3 flex items-center justify-between">
                <span className="text-sm font-semibold text-slate-800">{item.name}</span>
                <button onClick={onRemove} className="rounded p-1 text-slate-400 hover:bg-white hover:text-rose-600" aria-label="Hapus item"><Trash2 className="size-4" /></button>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                {item.fields.map((f) => (
                    <Field key={f.key} label={f.label} required={f.required} error={errors[`item.${chosen.uid}.${f.key}`]} className={f.type === 'textarea' || f.type === 'catalog' ? 'sm:col-span-2' : ''}>
                        {f.type === 'catalog' ? (
                            <Select value={val(f.key)} onChange={(e) => onSet(f.key, e.target.value)} disabled={!catalog.length}>
                                <option value="">{catalog.length ? 'Pilih dari katalog Inventaris SPBE' : 'Belum ada data yang cocok di Inventaris SPBE'}</option>
                                {catalog.map((a) => <option key={a.id} value={a.id}>{a.label} — {a.opd}</option>)}
                            </Select>
                        ) : f.type === 'textarea' ? (
                            <Textarea rows={2} value={val(f.key)} onChange={(e) => onSet(f.key, e.target.value)} />
                        ) : f.type === 'select' ? (
                            <Select value={val(f.key)} onChange={(e) => onSet(f.key, e.target.value)}>
                                <option value="">Pilih</option>
                                {(f.options ?? []).map((o) => <option key={o}>{o}</option>)}
                            </Select>
                        ) : (
                            <Input value={val(f.key)} onChange={(e) => onSet(f.key, e.target.value)} />
                        )}
                    </Field>
                ))}
            </div>
        </div>
    );
}
