import { ArrowDownToLine, FileText, Link2 } from 'lucide-react';
import { cn, fileSize } from '@/lib/utils';
import type { OutputData, StageData } from './types';

/**
 * Serah terima antartim di satu tahap (docs/28 R4): kiriman semua tim sebelumnya di jalurnya, bahan yang diharapkan tetapi
 * belum dikirim, dan kiriman tahap ini sendiri. Kiriman yang sudah diganti tetap terlihat dengan tanda.
 */
export function StageHandover({ s, className = 'mt-2 ml-5' }: { s: StageData; className?: string }) {
    const outputs = [...(s.outputs ?? [])].sort((a, b) => Number(a.replaced) - Number(b.replaced));
    const received = s.received ?? [];
    const missing = (s.needs ?? []).filter((n) => !n.outputs.length);
    if (!outputs.length && !received.length && !missing.length) return null;
    return (
        <div className={cn('space-y-2', className)}>
            {(received.length > 0 || missing.length > 0) && (
                <div className="space-y-2 rounded-lg bg-violet-50/50 px-3 py-2 ring-1 ring-violet-100">
                    <p className="text-xs font-semibold text-violet-900">Bahan masuk dari tim lain</p>
                    {received.map((g) => (
                        <div key={g.key}>
                            <p className="text-xs text-slate-500">{g.from} ({g.team})</p>
                            <OutputItems outputs={g.outputs} />
                        </div>
                    ))}
                    {missing.map((n) => (
                        <p key={n.ref} className="text-sm text-slate-500">{n.label} ({n.package}): <span className="font-medium text-amber-700">belum dikirim</span></p>
                    ))}
                </div>
            )}
            {outputs.length > 0 && (
                <div className="rounded-lg bg-emerald-50/50 px-3 py-2 ring-1 ring-emerald-100">
                    <p className="mb-1 text-xs font-semibold text-emerald-900">Hasil kerja langkah ini</p>
                    <OutputItems outputs={outputs} />
                </div>
            )}
        </div>
    );
}

function OutputItems({ outputs }: { outputs: OutputData[] }) {
    return (
        <ul className="space-y-1">
            {outputs.map((o) => (
                <li key={o.id} className={cn(o.replaced && 'opacity-60')}>
                    {o.download || o.link ? <OutputLink o={o} /> : <span className="text-sm font-medium text-slate-700">{o.label}</span>}
                    {o.replaced && <span className="ml-1.5 rounded bg-slate-200 px-1.5 text-[11px] font-medium text-slate-700">Diganti</span>}
                    {o.text && <p className="text-sm break-words whitespace-pre-line text-slate-700">{o.text}</p>}
                </li>
            ))}
        </ul>
    );
}

export function OutputLink({ o }: { o: OutputData }) {
    const href = o.download ?? o.link ?? undefined;
    return (
        <a href={href} target={o.link ? '_blank' : undefined} rel="noopener noreferrer" className="inline-flex max-w-full items-center gap-1.5 text-sm text-brand-800 hover:underline">
            {o.download ? <FileText className="size-3.5 shrink-0" /> : <Link2 className="size-3.5 shrink-0" />}
            <span className="truncate">{o.label}</span>
            {o.file && <span className="truncate text-xs text-slate-400">{o.file}{o.size ? `, ${fileSize(o.size)}` : ''}</span>}
            {o.official && !o.replaced && <span className="shrink-0 rounded bg-emerald-100 px-1.5 text-[11px] font-medium text-emerald-800">Lampiran resmi</span>}
            {o.download && <ArrowDownToLine className="size-3.5 shrink-0 text-slate-400" />}
        </a>
    );
}
