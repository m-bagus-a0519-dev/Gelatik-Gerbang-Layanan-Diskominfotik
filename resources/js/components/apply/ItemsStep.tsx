import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ItemFields } from './ItemFields';
import type { Catalogs, Chosen, Group, ItemDef } from './types';

let uid = 1;

/**
 * Item kebutuhan per paket tim yang ditawarkan di fase itu. Dipakai langkah Kebutuhan di formulir pengajuan
 * dan kartu pembuka fase berikutnya.
 */
export function ItemsStep({ items, onItems, groups, itemById, catalogs, errors, required }: {
    items: Chosen[]; onItems: (items: Chosen[]) => void;
    groups: Group[]; itemById: Record<number, ItemDef>; catalogs: Catalogs; errors: Record<string, string>;
    /** Layanan mewajibkan minimal satu kebutuhan. */
    required?: boolean;
}) {
    const add = (g: Group, it: ItemDef) => onItems([...items, { uid: uid++, package_item_id: it.id, stage_key: g.stage_key, data: {} }]);
    const set = (u: number, k: string, v: string) => onItems(items.map((c) => (c.uid === u ? { ...c, data: { ...c.data, [k]: v } } : c)));
    const remove = (u: number) => onItems(items.filter((c) => c.uid !== u));
    return (
        <>
            {errors.items && <p role="alert" className="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">{errors.items}</p>}
            {groups.map((g) => {
                const mine = items.filter((c) => c.stage_key === g.stage_key);
                return (
                    <Card key={g.stage_key} className="p-5">
                        <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h3 className="font-semibold text-slate-900">{g.package}</h3>
                                <p className="text-sm text-slate-500">{g.team}{g.optional ? ' (langkah opsional)' : ''}</p>
                                {g.description && <p className="mt-1 max-w-2xl text-sm text-slate-600">{g.description}</p>}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {g.items.map((it) => <Button key={it.id} variant="secondary" size="sm" onClick={() => add(g, it)}><Plus /> {it.name}</Button>)}
                            </div>
                        </div>
                        {mine.length === 0 && <p className="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-500">{required && !items.length ? 'Belum ada kebutuhan. Pilih minimal satu.' : 'Belum ada kebutuhan. Tambahkan bila Anda membutuhkannya.'}</p>}
                        <div className="space-y-3">
                            {mine.map((c) => (
                                <ItemFields key={c.uid} chosen={c} item={itemById[c.package_item_id]} catalog={catalogs[itemById[c.package_item_id]?.catalog_source ?? ''] ?? []} errors={errors}
                                    onSet={(k, v) => set(c.uid, k, v)} onRemove={() => remove(c.uid)} />
                            ))}
                        </div>
                    </Card>
                );
            })}
        </>
    );
}
