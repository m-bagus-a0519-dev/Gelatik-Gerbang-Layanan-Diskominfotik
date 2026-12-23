import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Ceklis ganda berbentuk tombol: OPD bisa memilih lebih dari satu pilihan sekaligus. Nilainya daftar teks
 * dalam urutan pilihan asli. Gaya mengikuti ChoiceGroup layout "solid" agar serasi dengan isian kartu lain.
 */
export function CheckGroup({ value, onChange, options, label }: {
    value: string[] | undefined; onChange: (v: string[]) => void; options: string[]; label?: string;
}) {
    const picked = value ?? [];
    const toggle = (o: string) => onChange(picked.includes(o) ? picked.filter((x) => x !== o) : options.filter((x) => x === o || picked.includes(x)));
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-2">
            {options.map((o) => {
                const on = picked.includes(o);
                return (
                    <button
                        key={o}
                        type="button"
                        role="checkbox"
                        aria-checked={on}
                        onClick={() => toggle(o)}
                        className={cn(
                            'inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 ring-inset transition-colors',
                            on ? 'bg-brand-900 text-white ring-brand-900' : 'bg-white text-slate-700 ring-slate-200 hover:ring-slate-300',
                        )}
                    >
                        <span className={cn('flex size-4 items-center justify-center rounded border', on ? 'border-gold-300 bg-gold-400 text-brand-950' : 'border-slate-300 bg-white')}>
                            {on && <Check className="size-3" strokeWidth={3} />}
                        </span>
                        {o}
                    </button>
                );
            })}
        </div>
    );
}
