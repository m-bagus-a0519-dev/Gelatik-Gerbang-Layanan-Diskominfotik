import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Link2, Paperclip } from 'lucide-react';
import { useState } from 'react';
import { Button, buttonClass } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { FormDialog } from '@/components/ui/form-dialog';
import { KeyValueList } from '@/components/ui/key-value';
import { copyText } from '@/lib/copy';
import { formatDate } from '@/lib/utils';
import type { LetterInfo } from './types';

/** Kolom kanan permohonan tanpa akun (surat resmi atau bot): data surat, kontak pemohon, dan tautan status untuk diteruskan ke pemohon. */
export function LetterCard({ id, letter }: { id: number; letter: LetterInfo }) {
    const contact = [letter.contact_email && <a key="e" href={`mailto:${letter.contact_email}`} className="break-all text-brand-700 hover:underline">{letter.contact_email}</a>,
        letter.contact_phone && <a key="p" href={`tel:${letter.contact_phone.replace(/[^+\d]/g, '')}`} className="text-brand-700 hover:underline">{letter.contact_phone}</a>].filter(Boolean);
    const bot = letter.source === 'bot';
    return (
        <Card>
            <CardHeader title={bot ? 'Lewat bot' : 'Surat resmi'} description={bot ? `Diajukan lewat ${letter.via}. Identitas menurut pemohon; pastikan sebelum diproses.` : letter.entered_by ? `Diinput oleh ${letter.entered_by}` : undefined} />
            <CardBody>
                <KeyValueList items={[
                    ...(bot ? [] : [['Nomor', letter.number], ['Tanggal', formatDate(letter.date)]] as [string, string][]),
                    ...(letter.signatory ? [['Penandatangan', letter.signatory] as [string, string]] : []),
                    ['Kontak', <span key="k" className="flex flex-col items-end">{letter.contact_name}{contact}</span>],
                ]} />
                {letter.scan && (
                    <a href={letter.scan} className="mt-3 inline-flex max-w-full items-center gap-1.5 py-1 text-sm font-semibold text-brand-700 hover:underline">
                        <Paperclip className="size-4 shrink-0" /> <span className="truncate">{letter.scan_name ?? 'Pindaian surat'}</span>
                    </a>
                )}
                {letter.can_manage_link && <LinkBox id={id} link={letter.link ?? null} />}
            </CardBody>
        </Card>
    );
}

/** Salin, ganti, atau cabut tautan status. Siapa pun yang memegang tautan bisa membuka dan mengunduh hasilnya. */
function LinkBox({ id, link }: { id: number; link: string | null }) {
    const [copied, setCopied] = useState(false);
    const [ask, setAsk] = useState<'replace' | 'revoke' | null>(null);
    const copy = async () => {
        if (!(await copyText(link!))) return;
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };
    const run = () => {
        const opt = { preserveScroll: true, onSuccess: () => setAsk(null) };
        return ask === 'revoke' ? router.delete(`/permohonan/${id}/tautan`, opt) : router.post(`/permohonan/${id}/tautan`, {}, opt);
    };
    return (
        <div className="mt-4 border-t border-slate-100 pt-4">
            <p className="flex items-center gap-1.5 text-sm font-semibold text-slate-900"><Link2 className="size-4" /> Tautan untuk pemohon</p>
            {link ? (
                <>
                    <p className="mt-1 text-xs text-slate-500">Berisi status dan hasil, tanpa isian. Siapa pun yang memegangnya bisa mengunduh hasil.</p>
                    <input id="tautan-status" readOnly value={link} aria-label="Tautan status" onFocus={(e) => e.target.select()} className="mt-2 w-full truncate rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700 ring-1 ring-slate-200" />
                    <div className="mt-2 flex flex-wrap gap-2">
                        <Button size="sm" onClick={copy}>{copied ? <Check /> : <Copy />} {copied ? 'Tersalin' : 'Salin tautan'}</Button>
                        <a href={link} target="_blank" rel="noreferrer" className={buttonClass({ variant: 'secondary', size: 'sm' })}><ExternalLink /> Buka</a>
                    </div>
                    <div className="mt-2 flex gap-4 text-xs font-semibold">
                        <button type="button" className="py-1 text-brand-700 hover:underline" onClick={() => setAsk('replace')}>Ganti tautan</button>
                        <button type="button" className="py-1 text-rose-700 hover:underline" onClick={() => setAsk('revoke')}>Cabut</button>
                    </div>
                </>
            ) : (
                <>
                    <p className="mt-1 text-xs text-slate-500">Tautan sudah dicabut. Pemohon tidak bisa melihat status.</p>
                    <Button size="sm" className="mt-2" onClick={() => router.post(`/permohonan/${id}/tautan`, {}, { preserveScroll: true })}>Buat tautan baru</Button>
                </>
            )}
            {ask && (
                <FormDialog onClose={() => setAsk(null)} size="sm" danger={ask === 'revoke'} title={ask === 'revoke' ? 'Cabut tautan?' : 'Ganti tautan?'}
                    submitLabel={ask === 'revoke' ? 'Cabut tautan' : 'Ganti tautan'} icon={<Link2 />} onSubmit={run}>
                    <p className="text-sm text-slate-600">Tautan lama langsung tidak bisa dibuka. {ask === 'replace' && 'Kirim tautan baru ke pemohon.'}</p>
                </FormDialog>
            )}
        </div>
    );
}
