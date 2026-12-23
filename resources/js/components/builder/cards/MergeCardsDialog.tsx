import { Combine } from 'lucide-react';
import { useState } from 'react';
import { Checkbox } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { CardComponent, ServiceCardDef } from '@/types';

/** Kartu paket yang bisa digabung: kartu permintaan "saat pengajuan"/"saat tahap dimulai" milik tahap di fase itu. */
export interface MergeSource { id: number; title: string; team: string; teamCode: string | null; components: CardComponent[] }

/**
 * Gabungkan kartu: menyusun satu kartu layanan dari beberapa kartu paket yang mirip. Isian yang isian bakunya sama
 * hanya diambil sekali dan penerimanya digabung; tiap kartu sumber menjadi judul bagian.
 */
export function MergeCardsDialog({ sources, taken, onMerge, onClose }: {
    sources: MergeSource[]; taken: string[]; onMerge: (card: ServiceCardDef) => void; onClose: () => void;
}) {
    const [picked, setPicked] = useState<number[]>([]);
    const merge = () => {
        const chosen = sources.filter((s) => picked.includes(s.id));
        const comps: CardComponent[] = [];
        const keys = new Set<string>();
        const byField: Record<string, CardComponent> = {};
        chosen.forEach((s) => {
            if (chosen.length > 1) comps.push({ key: uniq(keys, `h_${s.id}`), type: 'heading', label: s.title });
            s.components.forEach((c) => {
                const to = s.teamCode ? [s.teamCode] : [];
                if (c.field && byField[c.field]) {
                    const prev = byField[c.field];
                    prev.recipients = [...new Set([...(prev.recipients ?? []), ...to])];
                    prev.required = prev.required || c.required;
                    return;
                }
                const copy: CardComponent = { ...c, key: uniq(keys, c.key), recipients: to };
                delete copy.value;
                comps.push(copy);
                if (c.field) byField[c.field] = copy;
            });
        });
        let key = 'kartu';
        for (let n = 1; taken.includes(key); n++) key = `kartu_${n}`;
        onMerge({ key, title: chosen[0]?.title ?? 'Kartu layanan', description: null, components: comps });
    };
    return (
        <FormDialog onClose={onClose} title="Gabungkan kartu paket" icon={<Combine />} submitLabel="Buat kartu layanan" disabled={!picked.length} onSubmit={merge}
            description="Pilih kartu paket yang isinya mirip. Hasilnya satu kartu layanan; beri isian baku pada kartu paket agar kartu aslinya tidak muncul lagi ke OPD.">
            {sources.length ? (
                <div className="space-y-2">
                    {sources.map((s) => (
                        <Checkbox key={s.id} label={`${s.title} — ${s.team}`} description={s.components.map((c) => c.label).join(', ')}
                            checked={picked.includes(s.id)} onChange={(v) => setPicked(v ? [...picked, s.id] : picked.filter((x) => x !== s.id))} />
                    ))}
                </div>
            ) : <p className="text-sm text-slate-500">Tahap di fase ini tidak punya kartu permintaan saat pengajuan atau saat tahap dimulai.</p>}
        </FormDialog>
    );
}

function uniq(keys: Set<string>, base: string): string {
    let k = base;
    for (let n = 2; keys.has(k); n++) k = `${base}_${n}`;
    keys.add(k);
    return k;
}
