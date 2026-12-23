import { router, usePage } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import type { SharedProps } from '@/types';

/** Kata sandi acak akun yang baru dibuat atau disetel ulang. Hanya ada di flash, jadi tampil satu kali. */
export function CredentialDialog() {
    const incoming = usePage<SharedProps>().props.flash?.credential;
    const [cred, setCred] = useState(incoming ?? null);
    const [copied, setCopied] = useState(false);
    useEffect(() => {
        if (incoming) {
            setCred(incoming);
            setCopied(false);
            // Buang dari riwayat peramban supaya tombol Back tidak menampilkannya lagi.
            router.replaceProp('flash.credential', null);
        }
    }, [incoming]);
    if (!cred) return null;
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(cred.password);
            setCopied(true);
        } catch {
            // Papan klip ditolak (mis. tanpa HTTPS): pengguna menyalin manual, teksnya bisa dipilih.
        }
    };
    return (
        <Dialog open onOpenChange={(v) => !v && setCred(null)} title="Kata sandi untuk disampaikan" size="sm" footer={<Button onClick={() => setCred(null)}>Selesai</Button>}>
            <p className="font-semibold text-slate-900">{cred.name}</p>
            <p className="text-sm text-slate-500">{cred.role} · {cred.email}</p>
            <div className="mt-4 flex items-center justify-between gap-3 rounded-xl bg-canvas px-4 py-3">
                <span className="min-w-0 break-all text-lg font-bold tracking-wide text-ink select-all">{cred.password}</span>
                <Button variant="secondary" size="sm" onClick={copy}>{copied ? <Check /> : <Copy />} {copied ? 'Tersalin' : 'Salin'}</Button>
            </div>
            <p className="mt-3 rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">Hanya tampil sekali. Sampaikan ke orangnya dan minta ia menggantinya lewat menu akun.</p>
        </Dialog>
    );
}
