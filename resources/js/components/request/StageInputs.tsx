import { Inbox } from 'lucide-react';
import { ComponentValue } from '@/components/CardFields';
import { cn } from '@/lib/utils';
import type { StageData } from './types';

/**
 * Bahan masuk dari OPD untuk satu tahap tim: isian kartu layanan yang ditujukan ke tim ini, sehingga tim tidak perlu
 * meminta ulang lewat kartu paket. Isian rahasia tampil hanya untuk tim penerima dan hilang setelah tahap selesai.
 */
export function StageInputs({ inputs, open, className = 'mt-2 ml-5' }: { inputs: NonNullable<StageData['inputs']>; open?: boolean; className?: string }) {
    return (
        <details open={open} className={cn('group rounded-lg bg-sky-50/50 ring-1 ring-sky-100', className)}>
            <summary className="flex cursor-pointer list-none items-center gap-2 px-3 py-2 text-sm font-medium text-sky-900">
                <Inbox className="size-4" /> Bahan masuk dari OPD ({inputs.reduce((n, g) => n + g.components.length, 0)} isian)
                <span className="ml-auto text-xs font-normal text-sky-700 group-open:hidden">Lihat</span>
            </summary>
            <div className="space-y-3 px-3 pb-3">
                {inputs.map((g) => (
                    <div key={g.card}>
                        <p className="mb-1.5 text-xs font-semibold text-slate-500">{g.card}{g.status === 'open' ? ' (belum diisi OPD)' : ''}</p>
                        <dl className="space-y-2 rounded-lg bg-white p-3 ring-1 ring-slate-100">
                            {g.components.map((c) => <ComponentValue key={c.key} c={c} />)}
                        </dl>
                    </div>
                ))}
            </div>
        </details>
    );
}
