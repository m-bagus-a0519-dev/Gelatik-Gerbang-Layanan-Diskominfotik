import { ComponentInput } from '@/components/CardFields';
import type { CardValue } from '@/types';
import { Card } from '@/components/ui/card';
import { Field, Input } from '@/components/ui/form';
import { isVisible } from '@/lib/card-visibility';
import type { ApplyData, SubmissionCard } from './types';

/**
 * Langkah pertama pengajuan: judul permohonan (kecuali diambil dari salah satu jawaban) lalu kartu yang diminta saat pengajuan. Kartu layanan (surat permohonan
 * dan isian bersama) tampil lebih dulu, disusul kartu paket tim yang isiannya belum tercakup kartu layanan.
 */
export function CardsStep({ cards, askTitle, data, onTitle, onValue, onFile, errors }: {
    cards: SubmissionCard[]; askTitle: boolean; data: Pick<ApplyData, 'title' | 'cards' | 'files' | 'kept'>; errors: Record<string, string>; onTitle: (v: string) => void;
    onValue: (cardId: number | string, key: string, v: CardValue) => void; onFile: (cardId: number | string, key: string, f: File | null) => void;
}) {
    return (
        <>
            {askTitle && <Card className="p-5">
                <Field label="Judul permohonan" required error={errors.title} hint="Nama singkat supaya permohonan ini mudah Anda kenali nanti.">
                    <Input value={data.title} onChange={(e) => onTitle(e.target.value)} />
                </Field>
            </Card>}
            {cards.map((cd) => (
                <Card key={cd.id} className="p-5">
                    <h3 className="font-semibold text-slate-900">{cd.title}</h3>
                    <p className="mb-4 text-sm text-slate-500">{cd.description ?? cd.team}</p>
                    {/* Kartu paket menyebut timnya agar OPD tahu siapa yang meminta; kartu layanan milik layanan itu sendiri. */}
                    {!cd.service && cd.team && cd.description && <p className="-mt-3 mb-4 text-xs text-slate-400">Diminta {cd.team}</p>}
                    <div className="space-y-4">
                        {cd.components.filter((c) => isVisible(c, cd.components, data.cards[cd.id] ?? {})).map((c) => (
                            <ComponentInput key={c.key} c={c} value={data.cards[cd.id]?.[c.key]} file={data.files[cd.id]?.[c.key]} kept={data.kept?.[cd.id]?.[c.key]}
                                onValue={(v) => onValue(cd.id, c.key, v as CardValue)} onFile={(f) => onFile(cd.id, c.key, f)}
                                error={errors[`card.${cd.id}.${c.key}`] ?? errors[`cards.${cd.id}.${c.key}`]} />
                        ))}
                    </div>
                </Card>
            ))}
        </>
    );
}
