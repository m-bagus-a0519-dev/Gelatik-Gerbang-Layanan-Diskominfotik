import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type ChoiceTone = 'brand' | 'success' | 'warning' | 'danger';
export interface Choice<T> { value: T; label: ReactNode; description?: ReactNode; tone?: ChoiceTone }

const active: Record<ChoiceTone, string> = {
    brand: 'bg-brand-50 text-brand-900 ring-brand-300',
    success: 'bg-emerald-50 text-emerald-800 ring-emerald-300',
    warning: 'bg-amber-50 text-amber-800 ring-amber-300',
    danger: 'bg-rose-50 text-rose-800 ring-rose-300',
};

/**
 * Pilihan tunggal berbentuk tombol. layout "row" = tombol sebaris, "grid" = kotak sama lebar,
 * "stack" = kartu bertumpuk dengan penjelasan, "solid" = tombol pilih isi gelap (untuk isian kartu OPD).
 */
export function ChoiceGroup<T extends string | number | boolean>({ value, onChange, options, layout = 'row', label }: {
    value: T | null | undefined; onChange: (v: T) => void; options: Choice<T>[]; layout?: 'row' | 'grid' | 'stack' | 'solid'; label?: string;
}) {
    return (
        <div role="radiogroup" aria-label={label} className={cn(layout === 'grid' ? 'grid gap-2' : layout === 'stack' ? 'space-y-2' : 'flex flex-wrap gap-2')}
            style={layout === 'grid' ? { gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` } : undefined}>
            {options.map((o) => {
                const on = value === o.value;
                return (
                    <button
                        key={String(o.value)}
                        type="button"
                        role="radio"
                        aria-checked={on}
                        onClick={() => onChange(o.value)}
                        className={cn(
                            'rounded-lg text-sm ring-1 ring-inset transition-colors',
                            layout === 'stack' ? 'block w-full px-4 py-3 text-left' : 'px-3 py-1.5 font-medium',
                            layout === 'solid'
                                ? on ? 'bg-brand-900 text-white ring-brand-900' : 'bg-white text-slate-700 ring-slate-200 hover:ring-slate-300'
                                : on ? active[o.tone ?? 'brand'] : 'bg-white text-slate-600 ring-slate-200 hover:ring-slate-300',
                        )}
                    >
                        <span className={cn(layout === 'stack' && 'block font-semibold text-slate-800')}>{o.label}</span>
                        {o.description && <span className="block text-xs text-slate-500">{o.description}</span>}
                    </button>
                );
            })}
        </div>
    );
}
