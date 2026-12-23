import { Lock } from 'lucide-react';
import { cn, formatDateTime } from '@/lib/utils';
import type { ActivityData } from './types';

/** Tab "Riwayat": linimasa aktivitas. Catatan internal diberi label (server sudah menyaringnya untuk OPD). */
export function Timeline({ activities }: { activities: ActivityData[] }) {
    return (
        <ol className="relative space-y-5 border-l border-slate-200 pl-6">
            {activities.map((a) => (
                <li key={a.id} className="relative">
                    <span className={cn('absolute -left-[29px] top-1 size-2.5 rounded-full ring-4 ring-white', a.internal ? 'bg-slate-400' : 'bg-brand-600')} />
                    <p className="text-sm text-slate-800">{a.description}</p>
                    <p className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                        <span>{formatDateTime(a.created_at)}</span>
                        {a.user && <span>{a.user}{a.role ? `, ${a.role}` : ''}</span>}
                        {a.internal && <span className="inline-flex items-center gap-1 rounded bg-slate-100 px-1.5 py-px text-[11px] text-slate-600"><Lock className="size-3" /> Internal</span>}
                    </p>
                </li>
            ))}
        </ol>
    );
}
