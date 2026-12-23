import { router, usePage } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { copyText } from '@/lib/copy';
import type { SharedProps } from '@/types';

/** Kunci akses atau rahasia webhook yang baru dibuat. Hanya ada di flash, jadi tampil satu kali. */
export function NewKeyDialog() {
    const incoming = usePage<SharedProps>().props.flash?.api_key;
    const [data, setData] = useState(incoming ?? null);
    useEffect(() => {
        if (incoming) {
            setData(incoming);
            // Buang dari riwayat peramban supaya tombol Back tidak menampilkannya lagi.
            router.replaceProp('flash.api_key', null);
        }
    }, [incoming]);
    if (!data) return null;
    return (
        <Dialog open onOpenChange={(v) => !v && setData(null)} title={data.key ? 'Kunci baru' : 'Rahasia webhook'} description={data.name} footer={<Button onClick={() => setData(null)}>Sudah saya simpan</Button>}>
            <div className="space-y-4">
                {data.key && <Secret label="Kunci akses" value={data.key} hint="Bot dan agen mengirimnya di header Authorization: Bearer; aplikasi di header X-Kunci-Aplikasi." />}
                {data.secret && <Secret label="Rahasia webhook" value={data.secret} hint="Dipakai server bot untuk memeriksa tanda tangan kabar dari portal." />}
                <p className="rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">Hanya tampil sekali dan tidak bisa dilihat lagi. Bila hilang, buat yang baru.</p>
            </div>
        </Dialog>
    );
}

function Secret({ label, value, hint }: { label: string; value: string; hint: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <div>
            <p className="text-sm font-semibold text-slate-900">{label}</p>
            <div className="mt-1.5 flex items-center justify-between gap-3 rounded-xl bg-canvas px-4 py-3">
                <code className="min-w-0 break-all text-sm text-ink select-all">{value}</code>
                <Button variant="secondary" size="sm" onClick={async () => setCopied(await copyText(value))}>{copied ? <Check /> : <Copy />} {copied ? 'Tersalin' : 'Salin'}</Button>
            </div>
            <p className="mt-1 text-xs text-slate-500">{hint}</p>
        </div>
    );
}
