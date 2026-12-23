import { router, useForm, usePage } from '@inertiajs/react';
import { Ban, CalendarDays, CheckCircle2, Clock } from 'lucide-react';
import { useState } from 'react';
import { kindTone, period, type AnnouncementRow, type AnnouncementTarget } from '@/components/announcement/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { FormDialog } from '@/components/ui/form-dialog';
import { Field, Textarea } from '@/components/ui/form';
import { PageHeader } from '@/components/ui/misc';
import Shell from '@/layouts/Shell';
import { formatDateTime } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Item extends AnnouncementRow {
    body: string;
    cancel_reason: string | null;
    can_cancel: boolean;
    targets: AnnouncementTarget[];
}

/** Detail pemberitahuan. OPD: isi + tombol konfirmasi. Internal: isi + status konfirmasi per OPD. */
export default function AnnouncementShow({ item }: { item: Item }) {
    const isOpd = usePage<SharedProps>().props.auth!.user.role === 'opd';
    const [cancelling, setCancelling] = useState(false);
    const pending = item.targets.filter((t) => !t.acknowledged_at);

    return (
        <Shell title={item.title} active="pemberitahuan">
            <PageHeader
                back={{ href: '/pemberitahuan', label: 'Pemberitahuan' }}
                title={item.title}
                description={`${item.sender}${item.created_by ? `, dikirim ${item.created_by}` : ''} · ${formatDateTime(item.created_at)}`}
                actions={item.can_cancel ? <Button variant="secondary" onClick={() => setCancelling(true)}><Ban /> Batalkan</Button> : undefined}
            />

            <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="space-y-6">
                    {item.cancelled && (
                        <div className="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">
                            <p className="font-semibold">Pemberitahuan ini dibatalkan.</p>
                            {item.cancel_reason && <p className="mt-0.5">{item.cancel_reason}</p>}
                        </div>
                    )}
                    <Card>
                        <CardBody className="pt-5">
                            <div className="mb-4 flex flex-wrap items-center gap-2">
                                <Badge tone={kindTone[item.kind] ?? 'slate'}>{item.kind_label}</Badge>
                                {period(item) && <span className="inline-flex items-center gap-1.5 text-sm text-slate-600"><CalendarDays className="size-4 text-slate-400" />{period(item)}</span>}
                            </div>
                            <p className="whitespace-pre-line text-[15px] leading-relaxed text-slate-800">{item.body}</p>
                        </CardBody>
                    </Card>

                    {isOpd && item.needs_ack && !item.cancelled && (
                        <Card className={item.can_ack ? 'ring-amber-200' : undefined}>
                            <CardBody className="flex flex-col gap-3 pt-5 sm:flex-row sm:items-center sm:justify-between">
                                {item.can_ack ? (
                                    <>
                                        <p className="text-sm text-slate-700">Tim pengirim meminta Anda menandai bahwa pemberitahuan ini sudah diterima.</p>
                                        <Button onClick={() => router.post(`/pemberitahuan/${item.id}/terima`, {}, { preserveScroll: true })}><CheckCircle2 /> Sudah kami terima</Button>
                                    </>
                                ) : (
                                    <p className="inline-flex items-center gap-2 text-sm font-medium text-emerald-700"><CheckCircle2 className="size-4" /> OPD Anda sudah mengonfirmasi pemberitahuan ini.</p>
                                )}
                            </CardBody>
                        </Card>
                    )}
                </div>

                {!isOpd && (
                    <Card>
                        <CardHeader
                            title={item.needs_ack ? 'Konfirmasi OPD' : 'OPD tujuan'}
                            description={item.needs_ack ? `${item.ack_count} dari ${item.target_count} OPD sudah menandai diterima.` : 'Pemberitahuan ini tidak meminta konfirmasi.'}
                        />
                        <ul className="max-h-[28rem] divide-y divide-slate-100 overflow-y-auto border-t border-slate-100 scrollbar-thin">
                            {[...pending, ...item.targets.filter((t) => t.acknowledged_at)].map((t) => (
                                <li key={t.id} className="flex items-start justify-between gap-3 px-5 py-2.5 text-sm">
                                    <span className="text-slate-800">{t.name}</span>
                                    {item.needs_ack && (t.acknowledged_at
                                        ? <span className="shrink-0 text-right text-xs text-emerald-700" title={t.acknowledged_by ?? undefined}><CheckCircle2 className="mr-1 inline size-3.5" />{formatDateTime(t.acknowledged_at)}</span>
                                        : <span className="inline-flex shrink-0 items-center gap-1 text-xs text-slate-400"><Clock className="size-3.5" /> Belum</span>)}
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>

            {cancelling && <CancelDialog id={item.id} onClose={() => setCancelling(false)} />}
        </Shell>
    );
}

function CancelDialog({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <FormDialog onClose={onClose} title="Batalkan pemberitahuan" description="OPD tujuan akan menerima notifikasi pembatalan beserta alasannya." danger
            submitLabel="Batalkan pemberitahuan" icon={<Ban />} processing={form.processing} disabled={!form.data.reason.trim()}
            onSubmit={() => form.post(`/pemberitahuan/${id}/batalkan`, { onSuccess: onClose, preserveScroll: true })}>
            <Field label="Alasan" required error={form.errors.reason}><Textarea rows={3} maxLength={500} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
        </FormDialog>
    );
}
