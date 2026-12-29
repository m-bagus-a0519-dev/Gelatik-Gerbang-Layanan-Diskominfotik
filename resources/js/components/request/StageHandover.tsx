import { ArrowDownToLine, FileText, Link2 } from 'lucide-react';
import { cn, fileSize } from '@/lib/utils';
import type { OutputData, StageData } from './types';

/**
 * Serah terima antartim di satu tahap (Fitur baris 36): keluaran yang dilampirkan tahap ini dan masukan dari tim lain
 * yang dibutuhkan paketnya. Masukan yang belum dikirim tim penghasilnya ditandai.
 */
export function StageHandover({ s, className = 'mt-2 ml-5' }: { s: StageData; className?: string }) {
    const outputs = s.outputs ?? [];
    const needs = s.needs ?? [];
    if (!outputs.length && !needs.length) return null;
    return (
        <div className={cn('space-y-2', className)}>
            {needs.length > 0 && (
                <div className="rounded-lg bg-violet-50/50 px-3 py-2 ring-1 ring-violet-100">
                    <p className="mb-1 text-xs font-semibold text-violet-900">Bahan masuk dari tim lain</p>
                    <ul className="space-y-1">
                        {needs.map((n) => (
                            <li key={n.ref} className="text-sm">
                                {n.outputs.length ? n.outputs.map((o) => <OutputLink key={o.id} o={o} />) : (
                                    <span className="text-slate-500">{n.label} ({n.package}): <span className="font-medium text-amber-700">belum dikirim</span></span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {outputs.length > 0 && (
                <div className="rounded-lg bg-emerald-50/50 px-3 py-2 ring-1 ring-emerald-100">
                    <p className="mb-1 text-xs font-semibold text-emerald-900">Hasil kerja langkah ini</p>
                    <ul className="space-y-1">{outputs.map((o) => <li key={o.id}><OutputLink o={o} /></li>)}</ul>
                </div>
            )}
        </div>
    );
}

export function OutputLink({ o }: { o: OutputData }) {
    const href = o.download ?? o.link ?? undefined;
    return (
        <a href={href} target={o.link ? '_blank' : undefined} rel="noopener noreferrer" className="inline-flex max-w-full items-center gap-1.5 text-sm text-brand-800 hover:underline">
            {o.download ? <FileText className="size-3.5 shrink-0" /> : <Link2 className="size-3.5 shrink-0" />}
            <span className="truncate">{o.label}</span>
            {o.file && <span className="truncate text-xs text-slate-400">{o.file}{o.size ? `, ${fileSize(o.size)}` : ''}</span>}
            {o.official && <span className="shrink-0 rounded bg-emerald-100 px-1.5 text-[11px] font-medium text-emerald-800">Lampiran resmi</span>}
            {o.download && <ArrowDownToLine className="size-3.5 shrink-0 text-slate-400" />}
        </a>
    );
}
