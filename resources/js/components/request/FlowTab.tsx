import { useMemo } from 'react';
import { FlowMap } from '@/components/FlowNodes';
import type { Definition, Layout } from '@/types';
import type { StageData } from './types';

const legend = [['#10b981', 'Selesai'], ['#3557ee', 'Dikerjakan'], ['#8b5cf6', 'Siap'], ['#f59e0b', 'Menunggu OPD'], ['#cbd5e1', 'Belum mulai']];

/** Tab "Peta alur": diagram layanan dengan warna status tiap tahap permohonan ini. */
export function FlowTab({ definition, layout, stages }: { definition: Definition; layout?: Layout | null; stages: StageData[] }) {
    const statuses = useMemo(() => Object.fromEntries(stages.map((s) => [s.key, s.status])), [stages]);
    const teams = useMemo(() => {
        const m: Record<string, { name: string; color: string }> = {};
        stages.forEach((s) => (m[s.team.code] = { name: s.team.name.replace(/^(Tim|Sub Tim) /, ''), color: s.team.color }));
        return m;
    }, [stages]);
    return (
        <div>
            <FlowMap definition={definition} layout={layout} statuses={statuses} teams={teams} height={Math.min(700, 60 + definition.phases.length * 210)} />
            <div className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                {legend.map(([c, l]) => <span key={l} className="flex items-center gap-1.5"><span className="h-3 w-1 rounded" style={{ background: c }} /> {l}</span>)}
                <span>Garis putus-putus abu-abu = otomatis menuju konsolidasi</span>
            </div>
        </div>
    );
}
