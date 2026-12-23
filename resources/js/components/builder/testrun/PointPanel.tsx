import { Bell, ClipboardList, FileOutput, Inbox, ListChecks, MousePointerClick } from 'lucide-react';
import { buildPreviewCard } from '@/components/package/preview';
import { CardBlock } from '@/components/request/CardBlock';
import type { PointView, Viewpoint } from './points';

/** Isi satu titik uji jalan: ringkasan, kartu yang tampil (memakai CardBlock), isian, tombol, keluaran, pemberitahuan. */
export function PointPanel({ p, view }: { p: PointView; view: Viewpoint }) {
    return (
        <div className="space-y-4">
            <div>
                <p className="text-xs font-semibold text-slate-500">{p.who}</p>
                <h3 className="text-lg font-semibold text-slate-900">{p.title}</h3>
                <p className="mt-1 text-sm text-slate-600">{p.summary}</p>
            </div>
            <List icon={<ListChecks className="size-4" />} title="Item kebutuhan yang ditawarkan" rows={p.items} />
            {p.cards.map((c, i) => (
                <div key={i} className="space-y-1">
                    {c.note && <p className="text-xs font-medium text-slate-500">{c.note}</p>}
                    <div inert className={c.note ? 'pointer-events-none select-none opacity-50' : 'pointer-events-none select-none'}>
                        <CardBlock card={previewCard(c, p.title, view)} />
                    </div>
                </div>
            ))}
            <List icon={<Inbox className="size-4" />} title={view === 'internal' ? 'Yang dibaca tim di titik ini' : 'Isian'} rows={p.inputs} />
            <List icon={<MousePointerClick className="size-4" />} title="Tombol yang tersedia" rows={p.actions} />
            <List icon={<FileOutput className="size-4" />} title="Keluaran / lampiran" rows={p.outputs} />
            <List icon={<Bell className="size-4" />} title="Pemberitahuan yang terkirim" rows={p.notify} />
            {!p.cards.length && !p.items.length && !p.inputs.length && !p.actions.length && (
                <p className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-500"><ClipboardList className="size-4" /> Tidak ada yang perlu diisi atau ditekan {view === 'opd' ? 'OPD' : 'tim'} di titik ini.</p>
            )}
        </div>
    );
}

/** Kartu pratinjau dengan nama tahap sebenarnya (UB-5); kartu layanan diberi label "Isian layanan". */
function previewCard(c: PointView['cards'][number], stage: string, view: Viewpoint) {
    const card = buildPreviewCard(c.card, c.team, view === 'opd' ? 'opd' : 'tim', 'belum');
    const service = c.team.name === 'Isian layanan';
    return { ...card, purpose: service ? 'service' : card.purpose, stage: card.stage ? { ...card.stage, name: stage } : card.stage };
}

function List({ icon, title, rows }: { icon: React.ReactNode; title: string; rows: string[] }) {
    if (!rows.length) return null;
    return (
        <div className="rounded-xl bg-white p-3 ring-1 ring-slate-200">
            <p className="mb-1.5 flex items-center gap-2 text-xs font-semibold text-slate-600">{icon} {title}</p>
            <ul className="space-y-1 text-sm text-slate-700">{rows.map((r, i) => <li key={i}>• {r}</li>)}</ul>
        </div>
    );
}
