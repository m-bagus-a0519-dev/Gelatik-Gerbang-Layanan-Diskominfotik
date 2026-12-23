import { cn } from '@/lib/utils';

export const STEPS = ['Nama layanan', 'Tim terlibat', 'Susun alur', 'Atur isi kotak', 'Periksa dan terbitkan'];

/** Penunjuk lima langkah; bebas diklik bolak-balik. */
export function Stepper({ step, onStep }: { step: number; onStep: (n: number) => void }) {
    return (
        <ol className="flex flex-wrap gap-2">
            {STEPS.map((label, i) => (
                <li key={label}>
                    <button type="button" onClick={() => onStep(i + 1)} aria-current={step === i + 1 ? 'step' : undefined}
                        className={cn('flex items-center gap-2 rounded-full py-1.5 pr-3.5 pl-1.5 text-sm font-medium ring-1 ring-inset',
                            step === i + 1 ? 'bg-brand-900 text-white ring-brand-900' : 'bg-white text-slate-600 ring-slate-200 hover:ring-slate-300')}>
                        <span className={cn('flex size-6 items-center justify-center rounded-full text-xs font-bold', step === i + 1 ? 'bg-gold-400 text-brand-950' : 'bg-slate-100')}>{i + 1}</span>
                        {label}
                    </button>
                </li>
            ))}
        </ol>
    );
}
