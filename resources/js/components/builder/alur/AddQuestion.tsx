import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { componentLabel } from '@/lib/utils';
import type { ComponentType } from '@/types';

const PRIMARY: ComponentType[] = ['text', 'upload', 'choice', 'date'];
const OTHERS = (Object.keys(componentLabel) as ComponentType[]).filter((t) => !PRIMARY.includes(t));

/** Tombol "Tambah pertanyaan" (docs/28 A5): ditekan, lalu pilih jenis jawabannya. */
export function AddQuestion({ onAdd }: { onAdd: (t: ComponentType) => void }) {
    const [open, setOpen] = useState(false);
    const group = (title: string, types: ComponentType[]) => (
        <div>
            <p className="mb-1.5 text-xs font-medium text-slate-500">{title}</p>
            <div className="grid grid-cols-2 gap-1.5">
                {types.map((t) => (
                    <button key={t} type="button" onClick={() => { setOpen(false); onAdd(t); }}
                        className="rounded-lg bg-white px-2.5 py-2 text-left text-sm text-slate-800 ring-1 ring-slate-200 hover:bg-brand-50 hover:ring-brand-300">{componentLabel[t]}</button>
                ))}
            </div>
        </div>
    );
    return (
        <div className="space-y-2">
            <Button size="sm" variant="secondary" className="w-full" aria-expanded={open} onClick={() => setOpen(!open)}><Plus /> Tambah pertanyaan</Button>
            {open && <div className="space-y-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">{group('Paling sering dipakai', PRIMARY)}{group('Lainnya', OTHERS)}</div>}
        </div>
    );
}
