import { Checkbox } from '@/components/ui/form';
import { Button } from '@/components/ui/button';
import type { PackageInfo } from '@/lib/flow';
import type { Definition, PhaseDef } from '@/types';

/**
 * Item kebutuhan yang ditawarkan ke OPD di satu fase (fase pertama: formulir pengajuan; fase lain: kartu pembuka).
 * Definisi lama tanpa daftar per fase menawarkan semua item saat pengajuan; tombol "Atur per fase" mengubahnya.
 */
export function ItemOfferPicker({ def, phase, packages, readOnly, onChange, onConvert }: {
    def: Definition; phase: PhaseDef; packages: PackageInfo[]; readOnly: boolean;
    onChange: (items: number[]) => void; onConvert: () => void;
}) {
    const legacy = def.phases.every((p) => p.items === undefined);
    const withItems = packages.filter((p) => p.item_list.length);
    if (!withItems.length) return <p className="text-sm text-slate-500">Paket di alur ini tidak punya item kebutuhan.</p>;
    if (legacy) {
        return (
            <div className="flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">
                <span className="flex-1">Bentuk lama: semua item ditawarkan di formulir pengajuan.</span>
                {!readOnly && <Button size="sm" variant="secondary" onClick={onConvert}>Atur per fase</Button>}
            </div>
        );
    }
    if (phase.opened_by === 'auto') return <p className="text-sm text-slate-500">Fase otomatis tidak menawarkan item. Tawarkan di fase sebelumnya.</p>;
    const chosen = phase.items ?? [];
    const elsewhere = new Set(def.phases.filter((p) => p.key !== phase.key).flatMap((p) => p.items ?? []));
    return (
        <fieldset disabled={readOnly} className="grid gap-3 sm:grid-cols-2">
            {withItems.map((p) => (
                <div key={p.code} className="space-y-1.5">
                    <p className="text-xs font-semibold text-slate-500">{p.name}</p>
                    {p.item_list.map((i) => (
                        <Checkbox key={i.id} label={i.name} description={elsewhere.has(i.id) ? 'Juga ditawarkan di fase lain' : i.description ?? undefined}
                            checked={chosen.includes(i.id)} onChange={(v) => onChange(v ? [...chosen, i.id] : chosen.filter((x) => x !== i.id))} />
                    ))}
                </div>
            ))}
        </fieldset>
    );
}
