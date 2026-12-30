import { useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Info, MessageSquareText, RefreshCw, Send, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { scrollToFirstError } from '@/lib/scroll-error';
import { ComponentInput, ComponentValue } from '@/components/CardFields';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { isVisible } from '@/lib/card-visibility';
import { cn, formatDateTime, tc } from '@/lib/utils';
import type { CardValue } from '@/types';
import type { Chosen } from '@/components/apply/types';
import { OpeningItems } from './OpeningItems';
import type { CardData } from './types';

export type { CardData } from './types';

const infoTone = {
    berhasil: { label: 'Berhasil', tone: 'green' as const, Icon: CheckCircle2 },
    perubahan: { label: 'Ada perubahan', tone: 'amber' as const, Icon: RefreshCw },
    masalah: { label: 'Ada masalah', tone: 'red' as const, Icon: AlertTriangle },
};

/** Satu kartu interaksi dengan OPD: tampilan isian, atau formulir respons bila OPD perlu mengisi. */
export function CardBlock({ card, highlight, openCount }: { card: CardData; highlight?: boolean; /** Banyaknya formulir yang masih terbuka. */ openCount?: number }) {
    const form = useForm<{ values: Record<string, CardValue>; files: Record<string, File>; items: Chosen[] }>({
        values: Object.fromEntries(card.components.filter((c) => c.initial !== undefined && c.initial !== null).map((c) => [c.key, c.initial as string])), files: {}, items: [],
    });
    const errs = form.errors as Record<string, string>;
    // Penolakan "Lengkapi dulu formulir lain" tidak berlaku lagi begitu formulir lain itu terkirim.
    useEffect(() => { form.clearErrors('card' as never); }, [openCount]);
    const color = tc(card.stage?.type === 'team' ? card.stage.color : 'violet');
    const info = card.info_status ? infoTone[card.info_status as keyof typeof infoTone] : null;
    const special = card.purpose === 'perbaikan' || card.purpose === 'tanya_opd';
    const opening = card.purpose === 'opening';

    return (
        <article className={cn('overflow-hidden rounded-2xl bg-white ring-1 shadow-soft', highlight ? 'ring-2 ring-gold-400' : 'ring-slate-200')}>
            <header className={cn('flex items-start gap-3 px-5 py-4', card.can_respond && 'bg-gold-50/60')}>
                <span className={cn('mt-1.5 size-2.5 shrink-0 rounded-full', color.dot)} />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h4 className="font-semibold text-slate-900">{card.title}</h4>
                        {card.kind === 'info' ? <Badge tone="sky">Informasi</Badge> : card.status === 'open' ? <Badge tone="gold" dot>Perlu diisi</Badge> : card.status === 'responded' ? <Badge tone="green">Sudah dikirim</Badge> : <Badge>Ditutup</Badge>}
                        {info && <Badge tone={info.tone}><info.Icon className="size-3" /> {info.label}</Badge>}
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {card.purpose === 'service' ? 'Isian layanan' : card.stage ? `${card.stage.team} — ${card.stage.name}` : 'Tim Verifikasi'} · {formatDateTime(card.created_at)}
                    </p>
                </div>
            </header>
            <div className="space-y-4 px-5 pb-5">
                {card.description && <p className="text-sm text-slate-600">{card.description}</p>}
                {card.message && (
                    <div className={cn('flex gap-3 rounded-xl p-3.5 text-sm', special ? 'bg-amber-50 text-amber-900 ring-1 ring-amber-200' : 'bg-slate-50 text-slate-700 ring-1 ring-slate-200')}>
                        {special ? <AlertTriangle className="size-4 shrink-0" /> : card.kind === 'info' ? <Info className="size-4 shrink-0 text-sky-600" /> : <MessageSquareText className="size-4 shrink-0 text-slate-500" />}
                        <p className="whitespace-pre-line">{card.message}</p>
                    </div>
                )}
                {card.can_respond ? (
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const el = e.currentTarget;
                            form.transform((d) => ({ ...d, items: d.items.map(({ uid: _u, ...rest }) => rest) }));
                            form.post(`/kartu/${card.id}/respons`, { forceFormData: true, preserveScroll: true, onError: () => scrollToFirstError(el) });
                        }}
                    >
                        {card.components.filter((c) => isVisible(c, card.components, form.data.values)).map((c) => (
                            <ComponentInput
                                key={c.key} c={c} value={form.data.values[c.key]} file={form.data.files[c.key]}
                                onValue={(v) => form.setData('values', { ...form.data.values, [c.key]: v as CardValue })}
                                onFile={(f) => form.setData('files', { ...form.data.files, [c.key]: f! })}
                                error={errs[`values.${c.key}`]}
                            />
                        ))}
                        {card.offer && <OpeningItems offer={card.offer} items={form.data.items} onItems={(v) => form.setData('items', v)} errors={errs} />}
                        {errs.card && <p className="text-sm font-medium text-rose-600">{errs.card}</p>}
                        <div className="flex justify-end">
                            <Button type="submit" variant={opening ? 'accent' : 'primary'} disabled={form.processing}>
                                <Send /> {opening ? 'Lanjutkan permohonan' : 'Kirim'}
                            </Button>
                        </div>
                    </form>
                ) : (
                    card.components.length > 0 && (
                        <dl className="space-y-2.5 rounded-xl bg-slate-50/60 p-4 ring-1 ring-slate-100">
                            {card.components.map((c) => <ComponentValue key={c.key} c={c} />)}
                            {card.responded_at && <p className="pt-1 text-xs text-slate-400">Dikirim {formatDateTime(card.responded_at)}</p>}
                        </dl>
                    )
                )}
                {card.status === 'closed' && card.close_reason && (
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 ring-1 ring-slate-200">Ditutup tim tanpa jawaban OPD. Alasan: {card.close_reason}</p>
                )}
                {card.can_close && <CloseCard id={card.id} />}
            </div>
        </article>
    );
}

/** Tombol tim untuk menutup kartu yang tidak lagi ditunggu jawabannya, agar tahap bisa ditandai selesai. */
function CloseCard({ id }: { id: number }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const errs = form.errors as Record<string, string>;
    return (
        <div className="flex justify-end border-t border-slate-100 pt-3">
            <Button variant="ghost" size="sm" onClick={() => setOpen(true)}><XCircle /> Tutup formulir tanpa jawaban</Button>
            {open && (
                <FormDialog onClose={() => setOpen(false)} title="Tutup formulir" icon={<XCircle />} submitLabel="Tutup formulir" processing={form.processing}
                    description="Pakai bila OPD tidak merespons, formulir salah kirim, atau data sudah diterima lewat jalur lain. OPD menerima pemberitahuan beserta alasannya."
                    disabled={!form.data.reason.trim()} onSubmit={() => form.post(`/kartu/${id}/tutup`, { preserveScroll: true, onSuccess: () => setOpen(false) })}>
                    <Field label="Alasan" required error={errs.reason}>
                        <Textarea rows={3} maxLength={500} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                    </Field>
                    {errs.card && <p className="text-sm font-medium text-rose-600">{errs.card}</p>}
                </FormDialog>
            )}
        </div>
    );
}
