import { usePage } from '@inertiajs/react';
import { AlertTriangle, Ban, Eye, FileArchive, MessageSquareWarning } from 'lucide-react';
import { useState } from 'react';
import { Icon } from '@/components/icons';
import { NotificationPromptCard } from '@/components/pwa/NotificationGate';
import { Slot } from '@/components/Slot';
import { CardBlock } from '@/components/request/CardBlock';
import { FlowTab } from '@/components/request/FlowTab';
import { LetterCard } from '@/components/request/LetterCard';
import { InquiryList } from '@/components/request/InquiryList';
import { ItemList } from '@/components/request/ItemList';
import { CancelDialog, CloseWaitDialog, InquiryDialog } from '@/components/request/RequestDialogs';
import { ActionPanel, SummaryCard, TeamProgress } from '@/components/request/RequestSidebar';
import { ProgressTrack } from '@/components/request/track/ProgressTrack';
import { ResultList } from '@/components/request/ResultList';
import { StageList } from '@/components/request/StageList';
import { Timeline } from '@/components/request/Timeline';
import type { RequestDetail } from '@/components/request/types';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClass } from '@/components/ui/button';
import { EmptyState, RequestStatusBadge } from '@/components/ui/misc';
import Shell from '@/layouts/Shell';
import { formatDate } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Halaman detail permohonan (semua peran). Halaman ini hanya menata letak; isi tiap bagian ada di
 * components/request/*. Data dan izin tombol datang dari RequestPresenter di server.
 */


export default function RequestShow(p: RequestDetail) {
    const { auth } = usePage<SharedProps>().props;
    const isOpd = auth!.user.role === 'opd';
    const r = p.request;
    const openCards = p.cards.filter((c) => c.can_respond);
    const otherCards = [...p.cards].reverse().filter((c) => !c.can_respond);
    const myStages = p.stages.filter((s) => s.can_act && s.actions.length > 0);
    const [dialog, setDialog] = useState<'cancel' | 'inquire' | 'close_wait' | null>(null);
    const [open, setOpen] = useState<string | null>(null);
    const toItems = () => { setOpen('item'); requestAnimationFrame(() => document.getElementById('bagian-item')?.scrollIntoView({ behavior: 'smooth' })); };
    const resultsFirst = isOpd && openCards.some((c) => c.purpose === 'opening');
    const results = p.results.length > 0 && <div className="mb-4"><ResultList results={p.results} /></div>;
    const openInquiries = p.inquiries.filter((q) => !q.answer);
    const toInquiries = () => { setOpen('pimpinan'); requestAnimationFrame(() => document.getElementById('bagian-pimpinan')?.scrollIntoView({ behavior: 'smooth' })); };

    // Rincian per langkah di bawah diagram: tim melihat tahapnya (bahan, tindakan, hasil); OPD melihat formulir langkah itu.
    const extra = (key: string) => {
        // Tahap milik pengguna sudah tampil di kotak tindakan di atas; jangan diulang di rincian langkah.
        const st = p.stages.filter((s) => s.key === key && !myStages.some((m) => m.id === s.id));
        const cards = p.cards.filter((c) => c.stage?.key === key && !c.can_respond);
        if (!st.length && !cards.length) return null;
        return (
            <div className="space-y-4 border-t border-slate-100 px-5 py-4">
                {!isOpd && st.length > 0 && <StageList stages={st} phases={p.phases} definition={p.definition} onDecideItems={toItems} />}
                <Slot name="request.detail.step" context={{ stageKey: key }} />
                {cards.length > 0 && (
                    <div className="space-y-3">
                        <p className="text-xs font-semibold text-slate-500">Formulir di langkah ini</p>
                        {cards.map((c) => <CardBlock key={c.id} card={c} />)}
                    </div>
                )}
            </div>
        );
    };
    const sections: { key: string; label: string; count?: number; body: React.ReactNode }[] = [
        { key: 'riwayat', label: 'Riwayat lengkap', body: <Timeline activities={p.activities} /> },
        { key: 'kartu', label: 'Semua formulir dengan OPD', count: otherCards.length, body: otherCards.length ? <div className="space-y-4">{otherCards.map((c) => <CardBlock key={c.id} card={c} />)}</div> : <EmptyState title="Belum ada formulir">Formulir dari tim akan muncul di sini.</EmptyState> },
        ...(p.items.length ? [{ key: 'item', label: 'Pilihan katalog yang diminta', count: p.items.length, body: <ItemList items={p.items} stages={p.stages} /> }] : []),
        // Peta dipasang saat dibuka: ukurannya tidak bisa dihitung selama bagiannya terlipat.
        { key: 'peta', label: 'Peta alur lengkap', body: open === 'peta' && <FlowTab definition={p.definition} layout={p.layout} stages={p.stages} /> },
        ...(!isOpd ? [{ key: 'pimpinan', label: 'Pertanyaan pimpinan', count: p.inquiries.length, body: <InquiryList inquiries={p.inquiries} /> }] : []),
    ];

    return (
        <Shell title={`${r.ticket_no} ${r.title}`} active="permohonan" wide>
            <div className="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div className="flex min-w-0 gap-4">
                    <span className="hidden size-12 shrink-0 items-center justify-center rounded-2xl bg-brand-900 text-gold-300 sm:flex">
                        <Icon name={r.service.icon} className="size-6" />
                    </span>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2 text-sm text-slate-500">
                            <span className="font-semibold tabular-nums text-slate-700">{r.ticket_no}</span>
                            <RequestStatusBadge status={r.display_status ?? r.status} />
                            {r.verification_mode === 'auto' && <Badge tone="red">Layanan darurat</Badge>}
                            {r.letter && <Badge tone="sky">{r.letter.source === 'bot' ? 'Lewat bot' : 'Dari surat resmi'}</Badge>}
                        </div>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900">{r.title}</h1>
                        <p className="mt-1 text-sm text-slate-500">{r.service.name} untuk {r.opd.name}, diajukan {r.user} pada {formatDate(r.submitted_at)}</p>
                    </div>
                </div>
                <div className="flex shrink-0 flex-wrap gap-2">
                    <a href={`/permohonan/${r.id}/ekspor`} className={buttonClass({ variant: 'secondary' })} title="ZIP berisi ringkasan, lampiran, dan hasil resmi">
                        <FileArchive /> Unduh paket dokumen
                    </a>
                    {r.can_inquire && <Button variant="secondary" onClick={() => setDialog('inquire')}><MessageSquareWarning /> Tanya / tegur tim</Button>}
                    {/* Satu tombol penghentian: OPD membatalkan; Tim Verifikasi menutup masa jeda "tidak dilanjutkan". Penolakan ada di menu Hentikan tahap verifikasi. */}
                    {(r.can_cancel || r.can_close_wait) && (
                        <Button variant="ghost" onClick={() => setDialog(r.can_cancel ? 'cancel' : 'close_wait')}><Ban /> Hentikan permohonan</Button>
                    )}
                </div>
            </div>

            {/* Titik pengecekan notifikasi (docs/14 §3): pita kecil di permohonan berjalan atau layar sukses pengajuan */}
            {!['selesai', 'ditolak', 'dibatalkan', 'tidak_dilanjutkan'].includes(r.status) && (
                <NotificationPromptCard
                    compact
                    title="Aktifkan notifikasi untuk permohonan ini"
                    description="Agar Anda tahu segera saat tim meminta data atau hasil akhir terbit."
                />
            )}

            {/* Keputusan UI/UX 16 Des (docs/07): tindakan dulu, lalu progres (diagram yang bisa diklik), lalu informasi terlipat. */}
            {!isOpd && openInquiries.length > 0 && (
                <div role="alert" className="mb-4 flex flex-col gap-3 rounded-xl bg-rose-50 px-4 py-3 ring-1 ring-rose-200 sm:flex-row sm:items-center">
                    <MessageSquareWarning className="size-5 shrink-0 text-rose-600" />
                    <p className="flex-1 text-sm text-rose-900">
                        <b className="font-semibold">{openInquiries[0].kind === 'teguran' ? 'Teguran' : 'Pertanyaan'} pimpinan:</b> "{openInquiries[0].message}" — {openInquiries[0].from}
                        {openInquiries.length > 1 && ` (+${openInquiries.length - 1} lainnya)`}
                    </p>
                    <Button variant="secondary" onClick={toInquiries}>Jawab</Button>
                </div>
            )}
            {/* Hasil bagian sebelumnya dibaca dulu sebelum OPD memutuskan melanjutkan. */}
            {resultsFirst && results}
            {isOpd && openCards.length > 0 && (
                <div className="mb-4 space-y-3">
                    <div className="flex items-center gap-2 text-sm font-semibold text-amber-700">
                        <AlertTriangle className="size-4" /> Perlu Anda isi: {openCards.length} formulir
                    </div>
                    {openCards.map((c) => <CardBlock key={c.id} card={c} highlight openCount={openCards.length} />)}
                </div>
            )}
            {!isOpd && openCards.length > 0 && (
                <details className="mb-4 rounded-2xl bg-amber-50 ring-1 ring-amber-200" open={!!r.letter}>
                    <summary className="cursor-pointer px-5 py-3.5 text-sm font-semibold text-amber-900">
                        Menunggu OPD: {openCards.length} formulir. Anda bisa mengisinya atas nama OPD.
                    </summary>
                    <div className="space-y-3 p-3 pt-0">
                        {r.letter && <p className="px-2 text-sm text-amber-900">Pemohon tidak punya akun. Minta datanya ke {r.letter.contact_name}{(r.letter.contact_phone || r.letter.contact_email) && ` (${[r.letter.contact_phone, r.letter.contact_email].filter(Boolean).join(', ')})`}, lalu isi di sini.</p>}
                        {openCards.map((c) => <CardBlock key={c.id} card={c} highlight openCount={openCards.length} />)}
                    </div>
                </details>
            )}
            {!isOpd && myStages.length > 0 && (
                <div className="mb-4 rounded-2xl ring-2 ring-emerald-600">
                    <ActionPanel stages={myStages} onDecideItems={toItems} />
                </div>
            )}
            {!isOpd && r.viewing_as_supervisor && myStages.length === 0 && (
                <div className="mb-4 flex flex-col gap-3 rounded-xl bg-amber-50 px-4 py-3 ring-1 ring-amber-200 sm:flex-row sm:items-center">
                    <Eye className="size-5 shrink-0 text-amber-700" />
                    <p className="flex-1 text-sm text-amber-950">
                        <b className="font-semibold">Anda melihat sebagai pengawas.</b> Anda dapat memantau kemajuan dan mengirim pertanyaan atau teguran ke tim dalam lingkup pengawasan, tanpa mengerjakan langkah tim.
                    </p>
                    {r.can_inquire && (
                        <Button variant="secondary" onClick={() => setDialog('inquire')}>
                            <MessageSquareWarning /> Tegur / Tanya tim
                        </Button>
                    )}
                </div>
            )}
            {!resultsFirst && results}

            {/* Tautan pemohon disalin tepat sesudah mengajukan, jadi tidak ditaruh di dasar halaman. */}
            {r.letter && <div className="mb-4"><LetterCard id={r.id} letter={r.letter} /></div>}

            <ProgressTrack definition={p.definition} stages={p.stages} closed={['selesai', 'ditolak', 'dibatalkan'].includes(r.status)} extra={extra} teamNames={p.teamNames} />

            <div className="mt-6 grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="min-w-0 space-y-2">
                    {sections.map((sec) => (
                        <details key={sec.key} id={`bagian-${sec.key}`} open={open === sec.key} onToggle={(e) => (e.currentTarget.open ? setOpen(sec.key) : open === sec.key && setOpen(null))}
                            className="rounded-xl bg-white ring-1 ring-slate-200">
                            <summary className="cursor-pointer px-5 py-3 text-sm font-semibold text-slate-800">
                                {sec.label}{sec.count ? <span className="ml-2 text-xs font-normal text-slate-500">({sec.count})</span> : null}
                            </summary>
                            <div className="border-t border-slate-100 p-5">{sec.body}</div>
                        </details>
                    ))}
                </div>
                <aside className="space-y-5">
                    <SummaryCard r={r} />
                    {isOpd && <TeamProgress stages={p.stages} />}
                    <Slot name="request.detail.aside" />
                </aside>
            </div>

            {dialog === 'cancel' && <CancelDialog id={r.id} onClose={() => setDialog(null)} />}
            {dialog === 'close_wait' && <CloseWaitDialog id={r.id} onClose={() => setDialog(null)} />}
            {dialog === 'inquire' && <InquiryDialog id={r.id} teams={p.inquiry_teams} onClose={() => setDialog(null)} />}
        </Shell>
    );
}
