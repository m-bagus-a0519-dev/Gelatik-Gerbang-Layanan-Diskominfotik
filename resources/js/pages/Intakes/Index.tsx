import { Link, router, useForm } from '@inertiajs/react';
import { Archive, Download, Link2, Phone } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { KeyValueList } from '@/components/ui/key-value';
import { EmptyState, PageHeader, Tabs } from '@/components/ui/misc';

import { Pagination } from '@/components/ui/pagination';
import Shell from '@/layouts/Shell';
import { cn, fileSize, formatDateTime, timeAgo, type Tone } from '@/lib/utils';
import type { Paginated } from '@/types';

interface Row { id: number; ticket: string; name: string; service: string; opd: string; status: string; status_label: string; created_at: string; late: boolean }
interface Candidate { id: number; name: string; email: string; opd?: string | null; same_email: boolean; same_opd: boolean }
interface Detail extends Row {
    via?: string | null; email?: string | null; phone?: string | null; title?: string | null; close_reason?: string | null; service_closed: string | null;
    answers: { label: string; value: string }[]; files: { name: string; size: number; url: string }[];
    account: { name: string; email: string } | null; request: { id: number; ticket: string } | null; candidates: Candidate[];
}

const tone: Record<string, Tone> = { baru: 'gold', dihubungi: 'sky', dilanjutkan: 'green', ditutup: 'slate' };

/** Titipan berkas dari bot untuk layanan yang butuh akun: daftar di kiri, rincian dan tindakan di kanan (docs/20 §5). */
export default function IntakesIndex({ intakes, picked, tab, openCount }: { intakes: Paginated<Row>; picked: Detail | null; tab: string; openCount: number }) {
    const pick = (id: number) => router.get('/titipan', { tab, id, page: intakes.current_page }, { preserveState: true, preserveScroll: true, replace: true });
    return (
        <Shell title="Titipan berkas" active="titipan" wide>
            <PageHeader title="Titipan berkas" description="Berkas dari bot untuk layanan yang membutuhkan akun. Belum menjadi permohonan." />
            <div className="mb-4"><Tabs value={tab} onChange={(t) => router.get('/titipan', { tab: t })} items={[{ value: 'buka', label: 'Perlu ditangani', count: openCount }, { value: 'selesai', label: 'Sudah ditangani' }]} /></div>
            {!intakes.data.length && !picked ? (
                <Card><EmptyState icon={<Archive />} title={tab === 'buka' ? 'Tidak ada titipan yang menunggu' : 'Belum ada titipan'}>Titipan muncul saat pemohon mengirim berkas lewat bot untuk layanan yang butuh akun.</EmptyState></Card>
            ) : (
                <div className="grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-[360px_minmax(0,1fr)] lg:items-start">
                    <div className="space-y-2">
                        {intakes.data.map((i) => (
                            <button key={i.id} type="button" onClick={() => pick(i.id)} className={cn('w-full rounded-2xl border bg-white px-4 py-3 text-left', picked?.id === i.id ? 'border-brand-400 ring-1 ring-brand-200' : 'border-line hover:border-slate-300')}>
                                <span className="flex items-center justify-between gap-2"><b className="truncate font-semibold text-ink">{i.name}</b><Badge tone={i.late ? 'amber' : tone[i.status]}>{i.late ? 'Lebih dari 30 hari' : i.status_label}</Badge></span>
                                <span className="mt-1 block truncate text-sm text-slate-700">{i.service}</span>
                                <span className="block truncate text-xs text-muted">{i.opd} · {timeAgo(i.created_at)}</span>
                            </button>
                        ))}
                        <Pagination page={intakes} />
                    </div>
                    {picked && <IntakeDetail key={`${picked.id}-${picked.status}`} i={picked} />}
                </div>
            )}
        </Shell>
    );
}

function IntakeDetail({ i }: { i: Detail }) {
    const [closing, setClosing] = useState(false);
    const [target, setTarget] = useState<Candidate | null>(null);
    const open = i.status === 'baru' || i.status === 'dihubungi';
    const close = useForm({ status: 'ditutup', reason: '' });
    const put = (status: string) => router.put(`/titipan/${i.id}`, { status }, { preserveScroll: true });
    return (
        <Card>
            <CardBody>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-bold text-ink">{i.service}</h2>
                        <p className="text-sm text-muted">Titipan {i.ticket}{i.via && ` · lewat ${i.via}`} · {formatDateTime(i.created_at)}</p>
                    </div>
                    <Badge tone={tone[i.status]}>{i.status_label}</Badge>
                </div>

                <h3 className="mt-5 mb-2 text-sm font-semibold text-slate-900">Identitas menurut pemohon</h3>
                <KeyValueList items={[
                    ['Nama', i.name], ['OPD', i.opd],
                    ...(i.email ? [['Email', <a key="e" href={`mailto:${i.email}`} className="break-all text-brand-700 hover:underline">{i.email}</a>] as [string, React.ReactNode]] : []),
                    ...(i.phone ? [['Nomor HP', <a key="p" href={`tel:${i.phone.replace(/[^+\d]/g, '')}`} className="text-brand-700 hover:underline">{i.phone}</a>] as [string, React.ReactNode]] : []),
                ]} />

                {(i.title || i.answers.length > 0) && (
                    <>
                        <h3 className="mt-5 mb-2 text-sm font-semibold text-slate-900">Isian</h3>
                        <dl className="space-y-2 text-sm">
                            {i.title && <div><dt className="text-xs text-slate-500">Judul</dt><dd className="text-slate-800">{i.title}</dd></div>}
                            {i.answers.map((a, n) => <div key={n}><dt className="text-xs text-slate-500">{a.label}</dt><dd className="whitespace-pre-line break-words text-slate-800">{a.value}</dd></div>)}
                        </dl>
                    </>
                )}
                {i.files.length > 0 && (
                    <>
                        <h3 className="mt-5 mb-2 text-sm font-semibold text-slate-900">Berkas</h3>
                        <ul className="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                            {i.files.map((f) => (
                                <li key={f.url}><a href={f.url} className="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-slate-50"><span className="min-w-0 truncate font-medium text-slate-800">{f.name}</span><span className="flex shrink-0 items-center gap-2 text-xs text-slate-500">{fileSize(f.size)} <Download className="size-4 text-brand-700" /></span></a></li>
                            ))}
                        </ul>
                    </>
                )}

                {open && (
                    <>
                        <p className="mt-5 rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-900">Pemohon sudah diberi tahu bahwa layanan ini butuh akun dan ia perlu menghubungi Tim Verifikasi.</p>
                        <h3 className="mt-5 mb-1 text-sm font-semibold text-slate-900">Tautkan ke akun</h3>
                        {i.service_closed ? <p className="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{i.service_closed} Titipan ini belum bisa ditautkan.</p> : i.candidates.length ? (
                            <ul className="mt-2 max-h-72 space-y-2 overflow-y-auto">
                                {i.candidates.map((c) => (
                                    <li key={c.id} className="flex items-center justify-between gap-3 rounded-xl px-4 py-3 ring-1 ring-slate-200">
                                        <span className="min-w-0 text-sm"><b className="block font-semibold text-slate-900">{c.name}</b><span className="block truncate text-xs text-slate-500">{c.email} · {c.opd ?? 'Tanpa OPD'}</span></span>
                                        <span className="flex shrink-0 items-center gap-2">{c.same_email && <Badge tone="green">Email sama</Badge>}{!c.same_opd && <Badge tone="amber">OPD berbeda</Badge>}<Button size="sm" variant="secondary" onClick={() => setTarget(c)}><Link2 /> Tautkan</Button></span>
                                    </li>
                                ))}
                            </ul>
                        ) : <p className="text-sm text-slate-500">Belum ada akun di OPD ini. Setelah pemohon punya akun, akunnya muncul di sini.</p>}
                        <div className="mt-5 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                            <Button variant="ghost" onClick={() => setClosing(true)}>Tutup titipan</Button>
                            {i.status === 'baru' && <Button onClick={() => put('dihubungi')}><Phone /> Tandai sudah dihubungi</Button>}
                        </div>
                    </>
                )}
                {i.account && (
                    <p className="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        Ditautkan ke {i.account.name} ({i.account.email}). {i.request ? <>Sudah menjadi permohonan <Link href={`/permohonan/${i.request.id}`} className="font-semibold underline">{i.request.ticket}</Link>.</> : i.service_closed ?? 'Menunggu ia memeriksa dan mengirim formulirnya.'}
                    </p>
                )}
                {i.status === 'ditutup' && (
                    <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-700">Ditutup. Alasan: {i.close_reason}<Button size="sm" variant="secondary" onClick={() => put('baru')}>Buka lagi</Button></div>
                )}
            </CardBody>
            {closing && (
                <FormDialog onClose={() => setClosing(false)} size="sm" title="Tutup titipan?" submitLabel="Tutup titipan" icon={<Archive />} processing={close.processing} disabled={!close.data.reason.trim()}
                    onSubmit={() => close.put(`/titipan/${i.id}`, { preserveScroll: true, onSuccess: () => setClosing(false) })}>
                    <Field label="Alasan (bisa dibaca pemohon lewat bot)" required error={close.errors.reason}><Textarea value={close.data.reason} onChange={(e) => close.setData('reason', e.target.value)} /></Field>
                </FormDialog>
            )}
            {target && (
                <FormDialog onClose={() => setTarget(null)} size="sm" title={`Tautkan ke ${target.name}?`} submitLabel="Tautkan" icon={<Link2 />}
                    onSubmit={() => router.post(`/titipan/${i.id}/tautkan`, { user_id: target.id }, { preserveScroll: true, onFinish: () => setTarget(null) })}>
                    <p className="text-sm text-slate-600">Isian dan berkas titipan ini akan terbuka bagi akun {target.email}. Pastikan orangnya benar{!target.same_email && ', karena emailnya berbeda dengan yang ditulis pemohon'}.</p>
                </FormDialog>
            )}
        </Card>
    );
}
