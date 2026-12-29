import { Copy, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn, showWhenLabel } from '@/lib/utils';
import { CardEditor } from './CardEditor';
import { CardPreview } from './CardPreview';
import { CopyCardDialog, type OtherCard } from './CopyCardDialog';
import { patchAt, type CardDef, type TemplateDef } from './types';

/** Tab "Kartu ke OPD": daftar kartu di kiri, editor di tengah, pratinjau di kanan. */
export function CardsTab({ cards, onChange, templates, team, otherCards = [], readOnly = false }: {
    cards: CardDef[]; onChange: (cards: CardDef[]) => void; templates: TemplateDef[]; team: { name: string; color: string }; otherCards?: OtherCard[]; readOnly?: boolean;
}) {
    const [sel, setSel] = useState(0);
    const [copying, setCopying] = useState(false);
    const card = cards[sel];
    const add = () => { onChange([...cards, { title: 'Formulir baru', kind: 'request', show_when: 'manual', components: [] }]); setSel(cards.length); };
    return (
        <div className="grid gap-5 lg:grid-cols-[240px_minmax(0,1fr)] 2xl:grid-cols-[240px_minmax(0,1fr)_380px]">
            <div className="space-y-2">
                {cards.map((c, i) => (
                    <button key={i} onClick={() => setSel(i)} className={cn('w-full rounded-xl p-3 text-left ring-1 ring-inset', i === sel ? 'bg-brand-50 ring-brand-300' : 'bg-white ring-slate-200 hover:ring-slate-300')}>
                        <p className="truncate text-sm font-semibold text-slate-900">{c.title || 'Formulir baru'}</p>
                        <p className="text-xs text-slate-500">{c.kind === 'info' ? 'Informasi' : 'Permintaan'} — {showWhenLabel[c.show_when]}</p>
                    </button>
                ))}
                {!readOnly && <Button variant="secondary" size="sm" className="w-full" onClick={add}><Plus /> Formulir</Button>}
                {!readOnly && otherCards.length > 0 && <Button variant="ghost" size="sm" className="w-full" onClick={() => setCopying(true)}><Copy /> Salin dari tugas lain</Button>}
                {copying && (
                    <CopyCardDialog cards={otherCards} templateIds={templates.map((t) => t.id)} onClose={() => setCopying(false)}
                        onCopy={(c) => { onChange([...cards, c]); setSel(cards.length); setCopying(false); }} />
                )}
            </div>
            {card ? (
                <>
                    {/* UA-7: mode hanya lihat mengunci semua kolom dan tombol editor; daftar kartu dan pratinjau tetap bisa dipakai. */}
                    <fieldset disabled={readOnly} className="min-w-0">
                        <CardEditor card={card} templates={templates} onChange={(patch) => onChange(patchAt(cards, sel, patch))}
                            onRemove={() => { onChange(cards.filter((_, n) => n !== sel)); setSel(0); }} />
                    </fieldset>
                    <div className="lg:col-start-2 2xl:col-start-auto"><CardPreview key={sel} card={card} team={team} /></div>
                </>
            ) : <div />}
        </div>
    );
}
