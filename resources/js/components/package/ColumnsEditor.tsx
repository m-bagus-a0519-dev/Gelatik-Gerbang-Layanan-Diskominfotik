import { Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input, Select } from '@/components/ui/form';
import type { CardComponent } from '@/types';
import { patchAt, slug } from './types';

type Column = NonNullable<CardComponent['columns']>[number];

/** Kolom tabel isian berulang (F-5): nama dan jenis kolom, serta batas jumlah baris. */
export function ColumnsEditor({ c, onChange }: { c: CardComponent; onChange: (patch: Partial<CardComponent>) => void }) {
    const cols: Column[] = c.columns?.length ? c.columns : [];
    const set = (columns: Column[]) => onChange({ columns });
    return (
        <div className="mt-2 space-y-1.5">
            {cols.map((col, i) => (
                <div key={i} className="flex items-center gap-2">
                    <Input value={col.label} placeholder={`Kolom ${i + 1}`} aria-label={`Nama kolom ${i + 1}`}
                        onChange={(e) => set(patchAt(cols, i, { label: e.target.value, key: col.key || slug(e.target.value) }))} />
                    <Select className="w-32" value={col.type} aria-label={`Jenis kolom ${i + 1}`} onChange={(e) => set(patchAt(cols, i, { type: e.target.value as Column['type'] }))}>
                        <option value="text">Teks</option><option value="number">Angka</option><option value="date">Tanggal</option>
                    </Select>
                    <Button variant="ghost" size="icon" aria-label={`Hapus kolom ${i + 1}`} onClick={() => set(cols.filter((_, n) => n !== i))}><X /></Button>
                </div>
            ))}
            <div className="flex flex-wrap items-center gap-2">
                {cols.length < 8 && <Button variant="ghost" size="sm" onClick={() => set([...cols, { key: `kolom_${cols.length + 1}`, label: `Kolom ${cols.length + 1}`, type: 'text' }])}><Plus /> Kolom</Button>}
                <Input type="number" min={1} max={100} className="w-28" value={c.max_rows ?? ''} placeholder="Maks. baris" aria-label="Maksimal baris"
                    onChange={(e) => onChange({ max_rows: e.target.value === '' ? null : Number(e.target.value) })} />
            </div>
        </div>
    );
}
