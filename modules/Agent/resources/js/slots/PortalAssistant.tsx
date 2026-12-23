import { Link, router, usePage } from '@inertiajs/react';
import { MessageSquare, Send, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Item { judul: string; sub: string; tanda: string[]; url: string | null }
interface Msg { role: 'user' | 'assistant'; content: string; kartu?: Item[] }

const xsrf = () => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');

/**
 * Asisten portal (docs/23): mewakili pengguna yang login dan hanya membaca. Percakapan hanya ada di layar ini, tidak disimpan.
 */
export default function PortalAssistant({ smart }: { smart?: boolean }) {
    const user = usePage<SharedProps>().props.auth?.user;
    const [open, setOpen] = useState(false);
    const [input, setInput] = useState('');
    const [busy, setBusy] = useState(false);
    const [messages, setMessages] = useState<Msg[]>([]);
    const end = useRef<HTMLDivElement>(null);
    useEffect(() => { end.current?.scrollIntoView({ block: 'end' }); }, [messages, busy]);
    if (!user) return null;

    const quick = user.role === 'opd'
        ? [{ alat: 'cari_permohonan', label: 'Permohonan saya' }, { alat: 'perlu_perhatian', label: 'Yang menunggu saya' }, { alat: 'cari_layanan', label: 'Daftar layanan' }]
        : [{ alat: 'perlu_perhatian', label: 'Yang perlu perhatian' }, { alat: 'cari_permohonan', label: 'Permohonan terbaru' }, { alat: 'cari_layanan', label: 'Daftar layanan' }];

    const send = async (text: string, alat?: string) => {
        const said: Msg[] = [...messages, { role: 'user', content: text }];
        setMessages(said);
        setInput('');
        setBusy(true);
        let reply: Msg = { role: 'assistant', content: 'Asisten sedang tidak bisa menjawab. Coba lagi sebentar.' };
        try {
            const res = await fetch('/asisten', {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify(alat ? { alat } : { pesan: said.slice(-10).map(({ role, content }) => ({ role, content: content.slice(0, 4000) })) }),
            });
            if (res.ok) {
                const d = await res.json();
                reply = { role: 'assistant', content: d.teks, kartu: d.kartu };
                if (d.buka) router.visit(d.buka, { preserveState: false });
            } else if (res.status === 429) reply.content = 'Terlalu banyak pertanyaan sekaligus. Tunggu sebentar.';
            else if (res.status === 419 || res.status === 401) reply.content = 'Sesi Anda sudah berakhir. Muat ulang halaman, lalu login lagi.';
        } catch { /* luring: pesan bawaan */ }
        setMessages([...said, reply]);
        setBusy(false);
    };

    return (
        <div data-tombol-mengambang className="fixed right-4 bottom-[calc(8.25rem+env(safe-area-inset-bottom))] z-40 md:right-5 md:bottom-5">
            {open && (
                <div role="dialog" aria-label="Asisten portal" className="mb-3 flex max-h-[min(34rem,64dvh)] w-[380px] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-lift">
                    <div className="flex items-center justify-between bg-brand-900 px-4 py-3 text-white">
                        <div>
                            <p className="text-sm font-bold leading-tight">Asisten portal</p>
                            <p className="text-xs text-brand-100">Melihat yang boleh Anda lihat. Tidak bisa mengubah apa pun.</p>
                        </div>
                        <button type="button" onClick={() => setOpen(false)} aria-label="Tutup asisten" className="rounded-lg p-2 text-brand-100 hover:bg-white/10"><X className="size-4" /></button>
                    </div>
                    <div className="flex-1 space-y-3 overflow-y-auto bg-canvas p-4 text-sm" aria-live="polite">
                        {messages.length === 0 && <p className="text-slate-600">{smart ? 'Tanyakan kondisi permohonan, syarat layanan, atau halaman yang Anda cari.' : 'Ketik nomor tiket, judul, nama OPD, atau nama layanan. Atau pilih salah satu di bawah.'}</p>}
                        {messages.map((m, i) => (
                            <div key={i} className={m.role === 'user' ? 'flex justify-end' : ''}>
                                <p className={cn('w-fit max-w-[90%] whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5', m.role === 'user' ? 'bg-brand-900 text-white' : 'border border-line bg-white text-ink')}>{m.content}</p>
                                {!!m.kartu?.length && (
                                    <ul className="mt-2 space-y-1.5">
                                        {m.kartu.map((k, n) => {
                                            const body = <><b className="block font-semibold text-ink">{k.judul}</b><span className="block text-xs text-muted">{k.sub}</span>{k.tanda.length > 0 && <span className="mt-1.5 flex flex-wrap gap-1">{k.tanda.map((t) => <Badge key={t} tone={t.startsWith('tertahan') || t.startsWith('ada ') ? 'red' : 'slate'}>{t}</Badge>)}</span>}</>;
                                            const cls = 'block rounded-xl border border-line bg-white px-3.5 py-2.5';
                                            return <li key={n}>{k.url ? <Link href={k.url} className={cn(cls, 'hover:border-brand-300')}>{body}</Link> : <div className={cls}>{body}</div>}</li>;
                                        })}
                                    </ul>
                                )}
                            </div>
                        ))}
                        {busy && <p className="text-xs text-muted">Mencari…</p>}
                        <div ref={end} />
                    </div>
                    <div className="flex flex-wrap gap-1.5 border-t border-slate-100 px-3.5 pt-2.5">
                        {quick.map((q) => <button key={q.alat} type="button" disabled={busy} onClick={() => send(q.label, q.alat)} className="rounded-full border border-line bg-canvas px-3 py-1.5 text-xs font-medium text-ink hover:border-brand-300 disabled:opacity-50">{q.label}</button>)}
                    </div>
                    <form onSubmit={(e) => { e.preventDefault(); if (input.trim() && !busy) send(input.trim()); }} className="flex items-center gap-2 p-3.5">
                        <input value={input} onChange={(e) => setInput(e.target.value)} maxLength={1000} aria-label="Pertanyaan" placeholder={smart ? 'Tulis pertanyaan…' : 'Cari…'} className="h-10 min-w-0 flex-1 rounded-xl border border-line bg-canvas px-3 text-sm focus:border-brand-400 focus:bg-white focus:outline-none" />
                        <button type="submit" disabled={busy || !input.trim()} aria-label="Kirim" className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-900 text-gold-400 disabled:opacity-50"><Send className="size-4" /></button>
                    </form>
                </div>
            )}
            <button type="button" onClick={() => setOpen((v) => !v)} aria-expanded={open} aria-label="Asisten portal" className="ml-auto flex items-center gap-2 rounded-full bg-brand-900 p-3.5 text-sm font-bold text-white shadow-lift ring-1 ring-gold-400/30 hover:bg-brand-800 md:py-2.5 md:pr-4 md:pl-3.5">
                <MessageSquare className="size-5 text-gold-400" /> <span className="hidden md:inline">Tanya asisten</span>
            </button>
        </div>
    );
}
