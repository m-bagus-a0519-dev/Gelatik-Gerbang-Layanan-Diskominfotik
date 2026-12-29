import { Info } from 'lucide-react';
import { ComponentValue } from '@/components/CardFields';
import { Card } from '@/components/ui/card';
import { isVisible } from '@/lib/card-visibility';
import { fileSize, formatDate } from '@/lib/utils';
import { isDisplay, type CardComponent } from '@/types';
import type { ApplyData, Catalogs, ItemDef, SubmissionCard } from './types';

const fileText = (f?: { name: string; size: number } | null) => (f ? `${f.name} (${fileSize(f.size)})` : null);

/** Langkah terakhir pengajuan: semua pertanyaan beserta jawabannya, lalu penjelasan apa yang terjadi setelah dikirim. */
export function ReviewStep({ data, cards, catalogs, serviceName, emergency, onBehalf, itemById, serverError }: {
    data: ApplyData; cards: SubmissionCard[]; catalogs: Catalogs; serviceName: string; emergency: boolean; onBehalf?: boolean; itemById: Record<number, ItemDef>; serverError?: string;
}) {
    const letter = data.letter;
    const rows: [string, string][] = [
        ['Layanan', serviceName],
        ...(letter ? [
            ['Surat', `${letter.number}, ${formatDate(letter.date)}`], ['Pindaian surat', fileText(letter.file) ?? 'Tidak ada'],
            ...(letter.signatory ? [['Penanda tangan', letter.signatory]] : []),
            ['Kontak', [letter.contact_name, letter.contact_email, letter.contact_phone].filter(Boolean).join(' · ')],
        ] as [string, string][] : []),
    ];
    // Jawaban memakai tampilan yang sama dengan halaman permohonan. Isian bersyarat yang tersembunyi tidak dikirim, jadi tidak ditampilkan.
    const answers = (cd: SubmissionCard): CardComponent[] => cd.components
        .filter((c) => !isDisplay(c) && isVisible(c, cd.components, data.cards[cd.id] ?? {}))
        .map((c) => ({ ...c, verify: false, verify_hint: undefined, value: c.type === 'upload' ? fileText(data.files[cd.id]?.[c.key] ?? data.kept?.[cd.id]?.[c.key]) : data.cards[cd.id]?.[c.key] }) as CardComponent);
    return (
        <Card className="p-5">
            <h3 className="font-semibold break-words text-slate-900">{data.title}</h3>
            <p className="mt-1 text-sm text-slate-500">Periksa jawaban Anda. Tekan Kembali bila ada yang perlu diubah.</p>
            <dl className="mt-4 space-y-3">{rows.map(([label, v]) => <Row key={label} label={label} value={v} />)}</dl>
            {cards.map((cd) => {
                const list = answers(cd);
                return list.length > 0 && (
                    <Section key={cd.id} title={cd.title}>{list.map((c) => <ComponentValue key={c.key} c={c} />)}</Section>
                );
            })}
            {data.items.map((it) => {
                const item = itemById[it.package_item_id];
                const catalog = catalogs[item?.catalog_source ?? ''] ?? [];
                return item && (
                    <Section key={it.uid} title={item.name}>
                        {item.fields.map((f) => {
                            const v = it.data[f.key];
                            return <Row key={f.key} label={f.label} value={f.type === 'catalog' ? catalog.find((a) => String(a.id) === String(v))?.label : v} />;
                        })}
                    </Section>
                );
            })}
            <div className="mt-5 flex gap-3 rounded-xl bg-brand-50 p-4 text-sm text-brand-900 ring-1 ring-brand-100">
                <Info className="size-5 shrink-0" />
                <p>{onBehalf ? 'Permintaan data dan kabar dari tim akan masuk ke Tim Verifikasi. Setelah dikirim, Anda mendapat satu tautan status untuk diteruskan ke pemohon.' : emergency ? 'Permohonan langsung diteruskan ke tim.' : 'Permohonan akan diperiksa Tim Verifikasi lebih dulu. Bila ada kekurangan, Anda akan diminta memperbaiki lewat formulir di halaman permohonan.'}</p>
            </div>
            {serverError && <p className="mt-3 text-sm font-medium text-rose-600">{serverError}</p>}
        </Card>
    );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="mt-5 border-t border-slate-100 pt-4">
            <h4 className="mb-3 text-sm font-semibold text-slate-900">{title}</h4>
            <dl className="space-y-3">{children}</dl>
        </section>
    );
}

function Row({ label, value }: { label: string; value?: string }) {
    return <ComponentValue c={{ key: label, type: 'note', label, value } as CardComponent} />;
}
