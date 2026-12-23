import { router } from '@inertiajs/react';
import { Check, CheckCircle2, X } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/form';
import type { ItemData, StageData } from './types';

/** Tab "Item": daftar item permohonan beserta isiannya; tim pemilik tahap bisa menyetujui/menolak per item. */
export function ItemList({ items, stages }: { items: ItemData[]; stages: StageData[] }) {
    return <div className="space-y-3">{items.map((i) => <ItemRow key={i.id} item={i} stageName={stages.find((s) => s.key === i.stage_key)?.name} />)}</div>;
}

function ItemRow({ item: i, stageName }: { item: ItemData; stageName?: string }) {
    const [note, setNote] = useState('');
    const decide = (decision: 'approved' | 'rejected') => router.post(`/item/${i.id}/keputusan`, { decision, note }, { preserveScroll: true });
    return (
        <div className="rounded-xl p-4 ring-1 ring-slate-200">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-semibold text-slate-900">{i.catalog?.name ?? i.data.nama ?? i.data.subdomain ?? i.name}</p>
                    <p className="text-sm text-slate-500">{i.name} — {stageName ?? i.package}{i.catalog ? `, milik ${i.catalog.opd}` : ''}</p>
                </div>
                {i.decision === 'approved' && <Badge tone="green"><CheckCircle2 className="size-3" /> Disetujui</Badge>}
                {i.decision === 'rejected' && <Badge tone="red"><X className="size-3" /> Ditolak</Badge>}
                {!i.decision && <Badge>Belum diputuskan</Badge>}
            </div>
            <dl className="mt-3 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
                {i.fields.filter((f) => f.type !== 'catalog').map((f) => (
                    <div key={f.key}><dt className="text-xs text-slate-500">{f.label}</dt><dd className="text-slate-800">{i.data[f.key] || '—'}</dd></div>
                ))}
            </dl>
            {i.decision_note && <p className="mt-2 text-sm text-slate-600">Catatan tim: {i.decision_note}</p>}
            {i.can_decide && (
                <div className="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row">
                    <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder="Catatan keputusan (opsional)" className="h-8 flex-1" />
                    <Button size="sm" variant="secondary" onClick={() => decide('rejected')}><X /> Tolak</Button>
                    <Button size="sm" onClick={() => decide('approved')}><Check /> Setujui</Button>
                </div>
            )}
        </div>
    );
}
