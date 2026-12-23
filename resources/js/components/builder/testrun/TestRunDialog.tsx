import { useMemo, useState } from 'react';
import { FlowMap } from '@/components/FlowNodes';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Dialog } from '@/components/ui/dialog';
import { entryKey, type TeamInfo } from '@/lib/flow';
import type { Definition, Layout } from '@/types';
import { PointPanel } from './PointPanel';
import { pointFor, type Viewpoint } from './points';

/**
 * Uji jalan layanan di penyusun (Fitur baris 31): diagram alur draf ini; klik titik untuk melihat halaman yang tampil
 * ke OPD atau ke tim internal pada titik itu. Tidak membuat permohonan sungguhan dan tidak mengirim notifikasi.
 */
export function TestRunDialog({ def, layout, teams, open, onClose }: { def: Definition; layout: Layout | null; teams: TeamInfo[]; open: boolean; onClose: () => void }) {
    const [node, setNode] = useState(entryKey(def.phases[0]?.key ?? 'f1'));
    const [view, setView] = useState<Viewpoint>('opd');
    const point = useMemo(() => pointFor(def, teams, node, view), [def, teams, node, view]);
    const teamMap = useMemo(() => Object.fromEntries(teams.map((t) => [t.code, { name: t.name.replace(/^(Tim|Sub Tim) /, ''), color: t.color }])), [teams]);
    return (
        <Dialog open={open} onOpenChange={(v) => !v && onClose()} size="full" title="Uji jalan"
            description="Klik titik di diagram untuk melihat apa yang tampil pada titik itu. Tidak membuat permohonan dan tidak mengirim notifikasi. Versi terbit memakai paket saat terbit; draf memakai paket terkini (simpan draf dulu agar perubahan Anda ikut).">
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px]">
                <div className="space-y-2">
                    <FlowMap definition={def} layout={layout} teams={teamMap} height={600} statuses={{ [node]: 'in_progress' }} onNodeClick={setNode} />
                    <p className="text-xs text-slate-500">Titik biru = yang sedang dilihat.</p>
                </div>
                <div className="max-h-[620px] space-y-3 overflow-y-auto pr-1 scrollbar-thin">
                    <ChoiceGroup label="Lihat sebagai" value={view} onChange={setView} options={[{ value: 'opd', label: 'OPD' }, { value: 'internal', label: 'Tim internal' }]} />
                    {point ? <PointPanel p={point} view={view} /> : <p className="text-sm text-slate-500">Pilih titik di diagram.</p>}
                </div>
            </div>
        </Dialog>
    );
}
