import { AlertCircle, AlertTriangle, CheckCircle2, ChevronRight } from 'lucide-react';
import { blocking, type Issue } from '@/lib/flow-validate';
import { cn } from '@/lib/utils';

/**
 * Daftar masalah validasi alur; klik satu masalah untuk memilih tahap/fase/kartu penyebabnya.
 * Peringatan (kuning) tidak menahan terbit.
 */
export function IssueList({ issues, onPick }: { issues: Issue[]; onPick: (i: Issue) => void }) {
    const errors = blocking(issues);
    const warnings = issues.length - errors.length;
    return (
        <div className="px-4 py-3">
            {errors.length ? (
                <p className="mb-2 flex items-center gap-2 text-sm font-semibold text-rose-700"><AlertCircle className="size-4" /> {errors.length} hal perlu diperbaiki</p>
            ) : (
                <p className="mb-2 flex items-center gap-2 text-sm font-medium text-emerald-700"><CheckCircle2 className="size-4" /> Siap diterbitkan</p>
            )}
            {warnings > 0 && <p className="mb-2 flex items-center gap-2 text-xs font-medium text-amber-700"><AlertTriangle className="size-3.5" /> {warnings} peringatan, tidak menahan terbit</p>}
            {issues.length > 0 && (
                <ul className="max-h-72 space-y-1 overflow-y-auto scrollbar-thin">
                    {[...errors, ...issues.filter((i) => i.level === 'warning')].map((i, n) => (
                        <li key={n}>
                            <button onClick={() => onPick(i)} className={cn('flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs hover:bg-rose-50', i.level === 'warning' ? 'text-amber-800 hover:bg-amber-50' : 'text-slate-700')}><span className="min-w-0 flex-1">{i.message}</span><span className="flex shrink-0 items-center font-semibold">Buka <ChevronRight className="size-3.5" /></span></button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
