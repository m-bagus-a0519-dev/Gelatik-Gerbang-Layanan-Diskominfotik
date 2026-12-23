import { Info } from 'lucide-react';
import { Card } from '@/components/ui/card';
import { formatDate } from '@/lib/utils';
import type { ApplyData, ItemDef } from './types';

/** Langkah terakhir pengajuan: ringkasan isian dan penjelasan apa yang terjadi setelah dikirim. */
export function ReviewStep({ data, serviceName, emergency, onBehalf, itemById, serverError }: {
    data: ApplyData; serviceName: string; emergency: boolean; onBehalf?: boolean; itemById: Record<number, ItemDef>; serverError?: string;
}) {
    const fileCount = Object.values(data.files).reduce((n, f) => n + Object.values(f).filter(Boolean).length, 0) + (data.letter?.file ? 1 : 0)
        + Object.entries(data.kept ?? {}).reduce((n, [card, f]) => n + Object.keys(f).filter((k) => !data.files[card]?.[k]).length, 0);
    const rows: [string, string][] = [
        ...(data.letter ? [['Surat', `${data.letter.number}, ${formatDate(data.letter.date)}`], ['Kontak', [data.letter.contact_name, data.letter.contact_email, data.letter.contact_phone].filter(Boolean).join(' · ')]] as [string, string][] : []),
        ['Layanan', serviceName],
        ['Item dipilih', data.items.length ? data.items.map((c) => itemById[c.package_item_id]?.name).join(', ') : 'Tidak ada'],
        ['Dokumen', `${fileCount} berkas diunggah`],
    ];
    return (
        <Card className="p-5">
            <h3 className="font-semibold text-slate-900">{data.title}</h3>
            <dl className="mt-4 space-y-3 text-sm">
                {rows.map(([k, v]) => <div key={k} className="flex gap-4"><dt className="w-40 shrink-0 text-slate-500">{k}</dt><dd className="text-slate-800">{v}</dd></div>)}
            </dl>
            <div className="mt-5 flex gap-3 rounded-xl bg-brand-50 p-4 text-sm text-brand-900 ring-1 ring-brand-100">
                <Info className="size-5 shrink-0" />
                <p>{onBehalf ? 'Permintaan data dan kabar dari tim akan masuk ke Tim Verifikasi. Setelah dikirim, Anda mendapat satu tautan status untuk diteruskan ke pemohon.' : emergency ? 'Permohonan langsung diteruskan ke tim.' : 'Permohonan akan diperiksa Tim Verifikasi lebih dulu. Bila ada kekurangan, Anda akan diminta memperbaiki lewat kartu di halaman permohonan.'}</p>
            </div>
            {serverError && <p className="mt-3 text-sm font-medium text-rose-600">{serverError}</p>}
        </Card>
    );
}
