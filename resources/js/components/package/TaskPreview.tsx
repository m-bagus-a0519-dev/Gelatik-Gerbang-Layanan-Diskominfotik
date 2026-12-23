import { ArrowRight } from 'lucide-react';
import { Card } from '@/components/ui/card';
import { showWhenLabel } from '@/lib/utils';
import type { CardDef, NeedDef, UsageRow, WorkResult } from './types';

const chip = 'rounded-full bg-orange-50 px-2.5 py-1 text-orange-900 ring-1 ring-orange-300';

/** "Di alur layanan": tiap layanan aktif yang memakai tugas ini, dari OPD mengajukan sampai OPD menerima hasil. Baca-saja. */
export function FlowPreview({ usage, needs, name }: { usage: UsageRow[]; needs: NeedDef[]; name: string }) {
    return (
        <Card className="space-y-3 p-4">
            <h3 className="text-sm font-semibold text-slate-900">Di alur layanan</h3>
            {usage.length === 0 && <p className="text-sm text-slate-500">Belum dipakai layanan yang aktif. Setelah admin website memakainya, posisinya di alur tampil di sini.</p>}
            {usage.map((u) => {
                const fromOpd = needs.filter((n) => u.sources[n.key]?.kind === 'opd').map((n) => n.label);
                return (
                    <div key={`${u.service}-${u.stage}`} className="space-y-1">
                        <div className="flex flex-wrap items-center gap-1.5 text-xs">
                            <span className={chip}>OPD mengajukan</span>
                            {fromOpd.length > 0 && <span className="text-slate-500">{fromOpd.join(', ')}</span>}
                            <ArrowRight className="size-3.5 text-slate-400" />
                            <span className="rounded-lg bg-brand-50 px-2.5 py-1 font-semibold text-brand-900 ring-2 ring-brand-700">{name}</span>
                            <ArrowRight className="size-3.5 text-slate-400" />
                            <span className={chip}>OPD menerima hasil</span>
                        </div>
                        <p className="text-xs text-slate-500">Layanan {u.service}, langkah "{u.stage}" ({u.phase}).</p>
                    </div>
                );
            })}
        </Card>
    );
}

/** "Yang dilihat OPD": formulir tugas ini beserta kapan muncul, dan hasil kerja yang terbaca OPD. */
export function OpdPreview({ cards, results }: { cards: CardDef[]; results: WorkResult[] }) {
    const forOpd = results.filter((r) => r.official);
    return (
        <Card className="space-y-2 p-4">
            <h3 className="text-sm font-semibold text-slate-900">Yang dilihat OPD</h3>
            {cards.length === 0 && forOpd.length === 0 && <p className="text-sm text-slate-500">OPD tidak melihat apa pun dari tugas ini.</p>}
            <ul className="space-y-1 text-sm text-slate-700">
                {cards.map((c, i) => <li key={i}>Formulir "{c.title}" <span className="text-xs text-slate-500">({showWhenLabel[c.show_when]})</span></li>)}
                {forOpd.map((r) => <li key={r.key}>Hasil: {r.label} <span className="text-xs text-slate-500">(lampiran hasil resmi)</span></li>)}
            </ul>
        </Card>
    );
}
