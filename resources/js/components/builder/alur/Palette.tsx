import { Building2, GripVertical, Plus, ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import type { TeamInfo } from '@/lib/flow';
import { tc } from '@/lib/utils';
import { DRAG_TYPE } from './FlowCanvas';
import { VERIF } from './types';

export interface BoxChoice { what: string; label: string; icon: ReactNode; color?: string }

/** Kotak yang bisa ditambahkan: tim terpilih, Tim Verifikasi, dan Kotak OPD. */
export const boxChoices = (chosen: string[], teams: TeamInfo[]): BoxChoice[] => [
    ...chosen.filter((c) => c !== VERIF).map((c) => ({ what: c, label: teams.find((t) => t.code === c)?.name ?? c, icon: null, color: teams.find((t) => t.code === c)?.color })),
    ...(chosen.includes(VERIF) ? [{ what: VERIF, label: 'Tim Verifikasi', icon: <ShieldCheck className="size-4 text-amber-600" /> }] : []),
    { what: '@opd', label: 'Kotak OPD', icon: <Building2 className="size-4 text-brand-800" /> },
];

/** Daftar tim terpilih di samping kanvas; tombol + menyambungkannya sendiri, diseret = ditaruh bebas. */
export function Palette({ chosen, teams, onAdd }: { chosen: string[]; teams: TeamInfo[]; onAdd: (what: string) => void }) {
    return (
        <div className="space-y-2">
            <p className="text-xs font-semibold text-slate-500">Tekan + untuk menambah langkah</p>
            {boxChoices(chosen, teams).map((i) => (
                <div key={i.what} draggable onDragStart={(e) => e.dataTransfer.setData(DRAG_TYPE, i.what)}
                    className="flex cursor-grab items-center gap-2 rounded-lg bg-white px-2.5 py-2 text-sm font-medium text-slate-800 ring-1 ring-slate-200 hover:ring-brand-300">
                    <GripVertical className="size-4 text-slate-300" />
                    {i.icon ?? <span className={`size-3 shrink-0 rounded-full ${tc(i.color).dot}`} />}
                    <span className="min-w-0 flex-1 truncate">{i.label}</span>
                    <button type="button" onClick={() => onAdd(i.what)} aria-label={`Tambah kotak ${i.label}`} className="rounded p-0.5 text-slate-500 hover:bg-slate-100"><Plus className="size-4" /></button>
                </div>
            ))}
            <p className="text-xs text-slate-500">Tombol + di daftar ini menaruh kotak di urutan terakhir. Tombol + di garis menyisipkannya di tengah alur. Untuk alur bercabang, seret kotaknya ke kanvas lalu tarik garis dari titik kanan satu kotak ke titik kiri kotak lain.</p>
            <p className="text-xs text-slate-500">Bila perlu meminta data lagi ke OPD di tengah jalan, sisipkan Kotak OPD sebelum tim yang membutuhkannya.</p>
        </div>
    );
}
