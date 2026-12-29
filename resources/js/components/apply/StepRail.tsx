import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

const startsWhen: Record<string, string> = {
    submission: 'Mulai setelah permohonan dikirim.', opd: 'Mulai setelah Anda melanjutkan permohonan.', auto: 'Mulai sendiri setelah bagian sebelumnya selesai.',
};

/** Kolom kiri formulir pengajuan: langkah pengisian dan gambaran bagian yang akan dilalui. */
export function StepRail({ steps, step, phases }: { steps: { key: string; label: string }[]; step: number; phases: { name: string; opened_by: string; result_label?: string }[] }) {
    return (
        <aside className="space-y-6">
            <ol className="space-y-1">
                {steps.map((s, i) => (
                    <li key={s.key} className={cn('flex items-center gap-3 rounded-lg px-3 py-2 text-sm', i === step ? 'bg-white font-semibold text-brand-900 ring-1 ring-slate-200' : 'text-slate-500')}>
                        <span className={cn('flex size-6 items-center justify-center rounded-full text-xs font-bold', i < step ? 'bg-emerald-500 text-white' : i === step ? 'bg-brand-900 text-white' : 'bg-slate-200 text-slate-600')}>
                            {i < step ? <Check className="size-3.5" /> : i + 1}
                        </span>
                        {s.label}
                    </li>
                ))}
            </ol>
            <div className="rounded-xl bg-white p-4 ring-1 ring-slate-200">
                <p className="mb-3 text-xs font-semibold text-slate-500">Yang akan terjadi</p>
                <ol className="space-y-3">
                    {phases.map((p, i) => (
                        <li key={i} className="text-sm">
                            <p className="font-medium text-slate-800">{p.name}</p>
                            <p className="text-xs text-slate-500">{startsWhen[p.opened_by]}{p.result_label ? ` Hasilnya: ${p.result_label}.` : ''}</p>
                        </li>
                    ))}
                </ol>
            </div>
        </aside>
    );
}
