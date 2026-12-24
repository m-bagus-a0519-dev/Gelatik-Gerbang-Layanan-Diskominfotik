import { useMemo } from 'react';
import { ItemsStep } from '@/components/apply/ItemsStep';
import type { Catalogs, Chosen, Group } from '@/components/apply/types';

/** Item kebutuhan yang bisa dipilih OPD saat membuka fase berikutnya (mis. integrasi yang baru dibutuhkan di fase akhir). */
export function OpeningItems({ offer, items, onItems, errors }: {
    offer: { groups: Group[]; catalogs: Catalogs }; items: Chosen[]; onItems: (v: Chosen[]) => void; errors: Record<string, string>;
}) {
    const itemById = useMemo(() => Object.fromEntries(offer.groups.flatMap((g) => g.items.map((i) => [i.id, i]))), [offer.groups]);
    return (
        <div className="space-y-3 border-t border-slate-100 pt-4">
            <div>
                <p className="text-sm font-semibold text-slate-800">Kebutuhan untuk bagian ini</p>
                <p className="text-xs text-slate-500">Tambahkan bila Anda membutuhkannya. Boleh dikosongkan.</p>
            </div>
            <ItemsStep items={items} onItems={onItems} groups={offer.groups} itemById={itemById} catalogs={offer.catalogs} errors={errors} />
        </div>
    );
}
