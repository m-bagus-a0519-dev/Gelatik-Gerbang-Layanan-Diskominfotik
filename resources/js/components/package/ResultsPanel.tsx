import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox, Input } from '@/components/ui/form';
import { uniqueKey, type WorkResult } from './types';

/**
 * Kolom kanan editor tugas tim: "Hasil kerja tim", dikelompokkan untuk OPD (lampiran hasil resmi) dan untuk tim lain.
 * Hasil untuk tim lain yang belum dibutuhkan tugas mana pun diberi tanda.
 */
export function ResultsPanel({ results, onChange, readOnly }: { results: WorkResult[]; onChange: (r: WorkResult[]) => void; readOnly: boolean }) {
    return (
        <div className="space-y-3">
            <h3 className="text-sm font-semibold text-slate-600">Hasil kerja tim <span className="text-xs font-normal text-slate-500">(opsional)</span></h3>
            <Group title="Untuk OPD" tone="text-orange-800" official results={results} onChange={onChange} readOnly={readOnly}
                hint="Ikut hasil resmi sebagai lampiran dan terbaca OPD." />
            <Group title="Untuk tim lain" tone="text-sky-800" official={false} results={results} onChange={onChange} readOnly={readOnly}
                hint="Dibaca tim yang membutuhkannya; tidak terlihat OPD." />
        </div>
    );
}

function Group({ title, tone, official, results, onChange, readOnly, hint }: {
    title: string; tone: string; official: boolean; results: WorkResult[]; onChange: (r: WorkResult[]) => void; readOnly: boolean; hint: string;
}) {
    const [typed, setTyped] = useState('');
    const mine = results.filter((r) => !!r.official === official);
    const set = (key: string, patch: Partial<WorkResult>) => onChange(results.map((r) => (r.key === key ? { ...r, ...patch } : r)));
    const add = () => {
        if (!typed.trim()) return;
        onChange([...results, { key: uniqueKey(results.map((r) => r.key), typed), label: typed.trim(), required: false, official }]);
        setTyped('');
    };
    return (
        <section className="space-y-2 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
            <p className={`text-sm font-semibold ${tone}`}>{title}</p>
            <ul className="space-y-1.5">
                {mine.map((r) => (
                    <li key={r.key} className="rounded-lg bg-white p-2.5 ring-1 ring-slate-200">
                        <div className="flex items-start justify-between gap-2">
                            <Input value={r.label} aria-label="Nama hasil kerja" disabled={readOnly} onChange={(e) => set(r.key, { label: e.target.value })} />
                            {!readOnly && <button type="button" onClick={() => onChange(results.filter((x) => x.key !== r.key))} aria-label={`Hapus hasil ${r.label}`} className="mt-2 text-slate-400 hover:text-rose-600"><Trash2 className="size-3.5" /></button>}
                        </div>
                        <div className="mt-1.5"><Checkbox label="Wajib dilampirkan" checked={!!r.required} onChange={(v) => set(r.key, { required: v })} /></div>
                        {!official && (r.used_by ?? []).length === 0 && <p className="mt-1 text-[11px] font-medium text-amber-700">Belum dipakai tugas lain</p>}
                        {!official && (r.used_by ?? []).length > 0 && <p className="mt-1 text-[11px] text-slate-500">Dipakai: {r.used_by!.join(', ')}</p>}
                    </li>
                ))}
            </ul>
            {!readOnly && (
                <div className="flex gap-2">
                    <Input value={typed} placeholder="Nama hasil kerja baru" onChange={(e) => setTyped(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && add()} />
                    <Button variant="secondary" size="icon" aria-label={`Tambah hasil ${title.toLowerCase()}`} disabled={!typed.trim()} onClick={add}><Plus /></Button>
                </div>
            )}
            <p className="text-[11px] text-slate-500">{hint}</p>
        </section>
    );
}
