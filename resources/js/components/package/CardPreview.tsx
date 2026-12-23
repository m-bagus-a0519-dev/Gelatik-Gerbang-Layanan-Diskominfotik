import { useState } from 'react';
import { CardBlock } from '@/components/request/CardBlock';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { showWhenLabel } from '@/lib/utils';
import { buildPreviewCard, type PreviewState, type PreviewView } from './preview';
import type { CardDef } from './types';

/**
 * Pratinjau kartu seperti di halaman permohonan: memakai CardBlock yang sama. "Lihat sebagai" memilih OPD atau tim lain,
 * "Kondisi" memilih belum atau sudah diisi. Pratinjau tidak bisa diklik dan tidak mengirim apa pun.
 */
export function CardPreview({ card, team }: { card: CardDef; team: { name: string; color: string } }) {
    const [view, setView] = useState<PreviewView>('opd');
    const [state, setState] = useState<PreviewState>('belum');

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-end gap-x-6 gap-y-3">
                <ChoiceGroup label="Lihat sebagai" value={view} onChange={setView} options={[{ value: 'opd', label: 'OPD' }, { value: 'tim', label: 'Tim lain' }]} />
                <ChoiceGroup label="Kondisi" value={state} onChange={setState} options={[{ value: 'belum', label: 'Belum diisi' }, { value: 'sudah', label: 'Sudah dikirim' }]} />
            </div>
            <p className="text-xs text-slate-500">
                Muncul: {showWhenLabel[card.show_when]}
                {card.show_when === 'submission' && ' — OPD mengisinya di formulir pengajuan, lalu tampil seperti ini di permohonan'}
            </p>
            <div inert className="pointer-events-none select-none">
                <CardBlock card={buildPreviewCard(card, team, view, state)} />
            </div>
        </div>
    );
}
