import { Copy } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/ui/form-dialog';
import { Input } from '@/components/ui/form';
import { cn, showWhenLabel } from '@/lib/utils';
import type { CardComponent } from '@/types';
import type { CardDef } from './types';

export interface OtherCard { id: number; title: string; description?: string | null; kind: 'request' | 'info'; show_when: string; package: string; team: string; components: CardComponent[] }

/**
 * Salin formulir dari paket tim lain (temuan F-11) sebagai titik awal. Template milik tim di luar keluarga tim ini
 * dilepas karena tidak bisa dipakai; kartu salinan berdiri sendiri (perubahan kartu asal tidak ikut).
 */
export function CopyCardDialog({ cards, templateIds, onCopy, onClose }: {
    cards: OtherCard[]; templateIds: number[]; onCopy: (c: CardDef) => void; onClose: () => void;
}) {
    const [q, setQ] = useState('');
    const [pick, setPick] = useState<number | null>(null);
    const list = cards.filter((c) => `${c.title} ${c.package} ${c.team}`.toLowerCase().includes(q.toLowerCase()));
    const copy = () => {
        const c = cards.find((x) => x.id === pick);
        if (!c) return;
        onCopy({
            title: c.title, description: c.description, kind: c.kind, show_when: c.show_when,
            components: c.components.map((x) => ({ ...x, template_id: x.template_id && templateIds.includes(x.template_id) ? x.template_id : null })),
        });
    };
    return (
        <FormDialog onClose={onClose} title="Salin formulir dari tugas lain" icon={<Copy />} submitLabel="Salin formulir" disabled={!pick} onSubmit={copy}
            description="Formulir disalin ke tugas ini dan bisa diubah. Template milik tim lain dilepas.">
            <Input placeholder="Cari judul formulir, tugas, atau tim" value={q} onChange={(e) => setQ(e.target.value)} className="mb-3" />
            <div className="max-h-80 space-y-1.5 overflow-y-auto scrollbar-thin">
                {list.map((c) => (
                    <button key={c.id} type="button" onClick={() => setPick(c.id)}
                        className={cn('w-full rounded-lg px-3 py-2 text-left ring-1 ring-inset', pick === c.id ? 'bg-brand-50 ring-brand-300' : 'bg-white ring-slate-200 hover:ring-slate-300')}>
                        <p className="text-sm font-semibold text-slate-900">{c.title}</p>
                        <p className="text-xs text-slate-500">{c.package} — {c.team} · {c.kind === 'info' ? 'Informasi' : 'Permintaan'}, {showWhenLabel[c.show_when]} · {c.components.length} komponen</p>
                    </button>
                ))}
                {!list.length && <p className="text-sm text-slate-500">Tidak ada formulir yang cocok.</p>}
            </div>
        </FormDialog>
    );
}
