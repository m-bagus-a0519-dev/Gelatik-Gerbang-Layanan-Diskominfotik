import { Checkbox } from '@/components/ui/form';
import type { AnswerRef } from '../types';

/** Daftar centang jawaban OPD yang harus diganti saat mengembalikan ke OPD; dikelompokkan per formulir. */
export function AnswerPicker({ fields, value, onChange, error }: { fields: AnswerRef[]; value: string[]; onChange: (v: string[]) => void; error?: string }) {
    if (!fields.length) return null;
    const cards = [...new Set(fields.map((f) => f.card))];
    return (
        <fieldset>
            <legend className="text-sm font-semibold text-slate-800">Jawaban mana yang harus diganti OPD?</legend>
            <p className="mt-0.5 mb-2 text-xs text-slate-500">Jawaban baru menggantikan yang lama untuk semua tim. Yang lama tersimpan di formulir perbaikan.</p>
            <div className="max-h-64 space-y-3 overflow-y-auto rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                {cards.map((card) => (
                    <div key={card} className="space-y-2">
                        {cards.length > 1 && <p className="text-xs font-semibold text-slate-500">{card}</p>}
                        {fields.filter((f) => f.card === card).map((f) => (
                            <Checkbox key={f.ref} label={f.label} checked={value.includes(f.ref)} onChange={(on) => onChange(on ? [...value, f.ref] : value.filter((x) => x !== f.ref))} />
                        ))}
                    </div>
                ))}
            </div>
            {error && <p className="mt-1 text-xs font-medium text-rose-600">{error}</p>}
        </fieldset>
    );
}
