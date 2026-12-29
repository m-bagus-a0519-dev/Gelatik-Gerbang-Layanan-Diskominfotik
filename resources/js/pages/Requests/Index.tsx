import { Link, router, usePage } from '@inertiajs/react';
import { ArrowUpDown, Columns2, Inbox, List, SlidersHorizontal, X, MailPlus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { InquiryDialog } from '@/components/request/RequestDialogs';
import { RequestPreviewPanel } from '@/components/request/RequestPreviewPanel';
import { CompactRequestItem, OpdRequestCard, RequestRow } from '@/components/RequestRow';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Button, buttonClass } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Select } from '@/components/ui/form';
import { EmptyState, PageHeader, Tabs } from '@/components/ui/misc';
import { Pagination } from '@/components/ui/pagination';
import { SearchInput } from '@/components/ui/search-input';
import Shell from '@/layouts/Shell';
import { cn } from '@/lib/utils';
import type { Paginated, RequestSummary, SharedProps } from '@/types';

interface Props {
    requests: Paginated<RequestSummary>;
    filters: {
        tab: string;
        q?: string | null;
        status?: string | null;
        service?: string | null;
        team?: string | null;
        team_name?: string | null;
        lingkup?: string | null;
        sort?: string | null;
        pemohon?: string | null;
        jalur?: string | null;
    };
    channels: Record<string, string>;
    canEnterLetter: boolean;
    tabCounts?: Record<string, number>;
    services: { id: number; name: string }[];
    statuses: Record<string, string>;
}

const VIEW_KEY = 'permohonanDesktopView';

function readView(): 'split' | 'list' {
    try {
        const v = typeof window !== 'undefined' ? window.localStorage.getItem(VIEW_KEY) : null;
        return v === 'list' ? 'list' : 'split';
    } catch {
        return 'split';
    }
}

/**
 * Daftar permohonan adaptif (docs/17 §4):
 * - Desktop internal: pilihan mode Split-View (kiri daftar berkelompok + kanan pratinjau) atau Daftar penuh ber-header.
 * - Mobile internal: Compact Inbox berkelompok + ketuk kartu membuka BottomSheet pratinjau cepat.
 * - OPD (desktop & mobile): kartu lega 3 baris tanpa tampilan tabel admin.
 */
export default function RequestIndex({ requests, filters, tabCounts = {}, services, statuses, channels, canEnterLetter }: Props) {
    const user = usePage<SharedProps>().props.auth!.user;
    const isOpd = user.role === 'opd';
    const { work: worker, coordinate: coordinator, supervise: supervisor } = user.can;

    const go = (patch: Record<string, string | undefined>) => {
        const next: Record<string, string | undefined> = {
            tab: filters.tab,
            q: filters.q || undefined,
            status: filters.status || undefined,
            service: filters.service || undefined,
            team: filters.team || undefined,
            lingkup: filters.lingkup || undefined,
            pemohon: filters.pemohon || undefined,
            jalur: filters.jalur || undefined,
            sort: filters.sort && filters.sort !== 'updated' ? filters.sort : undefined,
            ...patch,
        };
        router.get('/permohonan', next, { preserveState: true, preserveScroll: true, replace: true });
    };

    const [viewMode, setViewMode] = useState<'split' | 'list'>(readView);
    const [selectedId, setSelectedId] = useState<number | null>(() => requests.data[0]?.id ?? null);
    const [mobilePreview, setMobilePreview] = useState<RequestSummary | null>(null);
    const [inquireTarget, setInquireTarget] = useState<RequestSummary | null>(null);

    const [filterOpen, setFilterOpen] = useState(false);
    const [draftStatus, setDraftStatus] = useState(filters.status ?? '');
    const [draftService, setDraftService] = useState(filters.service ?? '');
    const [draftSort, setDraftSort] = useState(filters.sort ?? 'updated');

    useEffect(() => {
        if (!requests.data.some((r) => r.id === selectedId)) {
            setSelectedId(requests.data[0]?.id ?? null);
        }
    }, [requests.data, selectedId]);

    const switchView = (mode: 'split' | 'list') => {
        setViewMode(mode);
        try {
            window.localStorage.setItem(VIEW_KEY, mode);
        } catch {
            // Abaikan.
        }
    };

    const selectedReq = useMemo(
        () => requests.data.find((r) => r.id === selectedId) ?? requests.data[0] ?? null,
        [requests.data, selectedId],
    );

    const urgentItems = useMemo(() => requests.data.filter((r) => r.is_emergency || r.is_stalled), [requests.data]);
    const normalItems = useMemo(() => requests.data.filter((r) => !r.is_emergency && !r.is_stalled), [requests.data]);

    const activeFilterCount =
        (filters.status ? 1 : 0) +
        (filters.service ? 1 : 0) +
        (filters.team ? 1 : 0) +
        (filters.lingkup ? 1 : 0) +
        (filters.jalur ? 1 : 0) +
        (filters.sort && filters.sort !== 'updated' ? 1 : 0);

    const activeServiceName = filters.service ? services.find((s) => String(s.id) === String(filters.service))?.name : null;
    const activeStatusName = filters.status ? statuses[filters.status] ?? filters.status : null;
    const sortLabels: Record<string, string> = {
        updated: 'Terbaru diperbarui',
        oldest: 'Terlama tidak bergerak',
        newest: 'Terbaru diajukan',
    };

    const openFilterSheet = () => {
        setDraftStatus(filters.status ?? '');
        setDraftService(filters.service ?? '');
        setDraftSort(filters.sort ?? 'updated');
        setFilterOpen(true);
    };

    const applyFilterSheet = () => {
        setFilterOpen(false);
        go({
            status: draftStatus || undefined,
            service: draftService || undefined,
            sort: draftSort !== 'updated' ? draftSort : undefined,
            page: undefined,
        });
    };

    const resetFilters = () => {
        setDraftStatus('');
        setDraftService('');
        setDraftSort('updated');
        setFilterOpen(false);
        go({ status: undefined, service: undefined, team: undefined, lingkup: undefined, jalur: undefined, sort: undefined, page: undefined });
    };

    const tabs = isOpd
        ? [
            { value: 'tindakan', label: 'Perlu Anda isi', count: tabCounts.tindakan },
            { value: 'berjalan', label: 'Berjalan', count: tabCounts.berjalan },
            { value: 'selesai', label: 'Ditutup' },
            { value: 'semua', label: 'Semua' },
        ]
        : [
            ...(worker ? [{ value: 'tindakan', label: 'Pekerjaan saya', count: tabCounts.tindakan }] : []),
            ...(worker || coordinator ? [{ value: 'tim', label: 'Tim saya', count: tabCounts.tim }] : []),
            ...(supervisor ? [{ value: 'pengawasan', label: 'Lingkup pengawasan', count: tabCounts.pengawasan }] : []),
            ...(!worker && !coordinator && !supervisor ? [{ value: 'tindakan', label: 'Berjalan', count: tabCounts.tindakan }] : []),
            { value: 'selesai', label: 'Ditutup' },
            { value: 'semua', label: 'Semua' },
        ];

    const renderFilterChips = () => {
        if (activeFilterCount === 0) return null;
        return (
            <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                {activeStatusName && (
                    <FilterChip label={`Status: ${activeStatusName}`} onRemove={() => go({ status: undefined, page: undefined })} />
                )}
                {activeServiceName && (
                    <FilterChip label={activeServiceName} onRemove={() => go({ service: undefined, page: undefined })} />
                )}
                {filters.team_name && (
                    <FilterChip label={`Tim: ${filters.team_name}`} onRemove={() => go({ team: undefined, page: undefined })} />
                )}
                {filters.lingkup && (
                    <FilterChip label={`Bidang ${filters.lingkup}`} onRemove={() => go({ lingkup: undefined, page: undefined })} />
                )}
                {filters.jalur && (
                    <FilterChip label={`Jalur: ${channels[filters.jalur]}`} onRemove={() => go({ jalur: undefined, page: undefined })} />
                )}
                {filters.sort && filters.sort !== 'updated' && (
                    <FilterChip label={sortLabels[filters.sort] ?? filters.sort} onRemove={() => go({ sort: undefined, page: undefined })} />
                )}
                {activeFilterCount > 1 && (
                    <button type="button" onClick={resetFilters} className="px-1.5 text-[11px] font-semibold text-muted hover:text-ink">
                        Hapus semua
                    </button>
                )}
            </div>
        );
    };

    const renderGroupedCompact = (onPick: (r: RequestSummary) => void, activeId: number | null) => (
        <div className="space-y-4">
            {urgentItems.length > 0 && (
                <div className="space-y-2">
                    <p className="px-1 text-[11px] font-extrabold uppercase tracking-wide text-[#8A1F1F]">
                        Darurat & tertahan ({urgentItems.length})
                    </p>
                    <div className="space-y-2">
                        {urgentItems.map((r) => (
                            <CompactRequestItem key={r.id} r={r} showOpd={!isOpd} selected={activeId === r.id} onSelect={() => onPick(r)} />
                        ))}
                    </div>
                </div>
            )}
            {normalItems.length > 0 && (
                <div className="space-y-2">
                    {urgentItems.length > 0 && (
                        <p className="px-1 text-[11px] font-bold uppercase tracking-wide text-muted">
                            Permohonan lainnya ({normalItems.length})
                        </p>
                    )}
                    <div className="space-y-2">
                        {normalItems.map((r) => (
                            <CompactRequestItem key={r.id} r={r} showOpd={!isOpd} selected={activeId === r.id} onSelect={() => onPick(r)} />
                        ))}
                    </div>
                </div>
            )}
        </div>
    );

    return (
        <Shell title={isOpd ? 'Permohonan saya' : 'Permohonan'} active="permohonan" wide={!isOpd && viewMode === 'split'}>
            <PageHeader
                title={isOpd ? (user.opd_level === 'admin' ? `Permohonan ${user.opd?.short || user.opd?.name}` : 'Permohonan saya') : worker ? 'Antrean kerja' : 'Permohonan'}
                description={
                    isOpd
                        ? user.opd_level === 'admin'
                            ? 'Sebagai Admin OPD, Anda melihat dan bisa melanjutkan semua permohonan di OPD ini.'
                            : 'Permohonan yang Anda ajukan sendiri.'
                        : worker && supervisor
                            ? 'Pekerjaan tim Anda dan permohonan dalam lingkup pengawasan.'
                            : worker
                                ? 'Permohonan yang punya langkah untuk tim Anda.'
                                : supervisor
                                    ? `Pantau permohonan dalam lingkup ${user.supervision_label ?? 'pengawasan'}.`
                                    : 'Pantau permohonan di semua tim.'
                }
                actions={
                    isOpd ? (
                        <Link href="/layanan" className={buttonClass()}>Ajukan layanan</Link>
                    ) : (
                        <div className="flex items-center gap-2">
                        {canEnterLetter && <Link href="/ajukan-surat" className={buttonClass({ variant: 'secondary' })}><MailPlus /> Ajukan dari surat</Link>}
                        <div className="hidden items-center rounded-xl bg-slate-200/70 p-0.5 text-xs font-semibold lg:inline-flex">
                            <button
                                type="button"
                                onClick={() => switchView('split')}
                                className={cn('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition', viewMode === 'split' ? 'bg-white text-ink shadow-soft' : 'text-muted hover:text-ink')}
                            >
                                <Columns2 className="size-3.5" /> Daftar dan rincian
                            </button>
                            <button
                                type="button"
                                onClick={() => switchView('list')}
                                className={cn('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition', viewMode === 'list' ? 'bg-white text-ink shadow-soft' : 'text-muted hover:text-ink')}
                            >
                                <List className="size-3.5" /> Daftar
                            </button>
                        </div>
                        </div>
                    )
                }
            />

            {user.opd_level === 'admin' && (
                <div className="mb-4">
                    <ChoiceGroup label="Pengaju permohonan" layout="solid" value={filters.pemohon ?? ''} onChange={(v) => go({ pemohon: v || undefined, page: undefined })}
                        options={[{ value: '', label: 'Semua di OPD saya' }, { value: 'saya', label: 'Diajukan saya' }]} />
                </div>
            )}

            {/* Bilah tab + pencarian + filter */}
            <div className="mb-4 rounded-2xl border border-line bg-white p-3.5 sm:px-5 sm:py-4">
                {/* Mobile pill tabs tanpa scrollbar */}
                <div className="-mx-1 mb-3 flex gap-1.5 overflow-x-auto px-1 pb-0.5 scrollbar-none md:hidden" role="tablist">
                    {tabs.map((it) => {
                        const on = filters.tab === it.value;
                        return (
                            <button
                                key={it.value}
                                type="button"
                                role="tab"
                                aria-selected={on}
                                onClick={() => go({ tab: it.value, page: undefined })}
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition',
                                    on ? 'bg-brand-900 text-white' : 'bg-canvas text-muted hover:text-ink',
                                )}
                            >
                                <span>{it.label}</span>
                                {it.count !== undefined && it.count > 0 && (
                                    <span className={cn('rounded-full px-1.5 text-[10px] font-bold', on ? 'bg-gold-400 text-brand-950' : 'bg-slate-200 text-slate-700')}>
                                        {it.count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* Desktop tabs */}
                <div className="mb-3 hidden md:block">
                    <Tabs value={filters.tab} onChange={(tab) => go({ tab, page: undefined })} items={tabs} />
                </div>

                <div className="flex items-center gap-2 sm:flex-wrap xl:flex-nowrap">
                    <div className="min-w-0 flex-1">
                        <SearchInput
                            initial={filters.q ?? undefined}
                            onSearch={(q) => go({ q, page: undefined })}
                            placeholder={isOpd ? 'Cari judul atau nomor tiket' : 'Cari judul, nomor tiket, atau nama OPD'}
                        />
                    </div>

                    {/* Tombol Filter khusus HP */}
                    <button
                        type="button"
                        onClick={openFilterSheet}
                        className={cn(
                            'relative flex h-10 shrink-0 items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold transition sm:hidden',
                            activeFilterCount > 0 ? 'border-brand-900 bg-brand-900 text-gold-400' : 'border-line bg-white text-ink hover:bg-slate-50',
                        )}
                    >
                        <SlidersHorizontal className="size-4" />
                        <span>Filter</span>
                        {activeFilterCount > 0 && (
                            <span className="flex size-4 items-center justify-center rounded-full bg-gold-400 text-[10px] font-extrabold text-brand-950">
                                {activeFilterCount}
                            </span>
                        )}
                    </button>

                    {/* Saringan layar lebar; di bawah xl memakai baris sendiri supaya kotak cari tidak terjepit */}
                    <div className="hidden w-full items-center gap-2 sm:flex xl:w-auto">
                        <Select value={filters.status ?? ''} onChange={(e) => go({ status: e.target.value || undefined, page: undefined })} className="min-w-0 flex-1 xl:w-44 xl:flex-none">
                            <option value="">Semua status</option>
                            {Object.entries(statuses).filter(([k]) => k !== 'draft').map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </Select>
                        <Select value={filters.service ?? ''} onChange={(e) => go({ service: e.target.value || undefined, page: undefined })} className="min-w-0 flex-1 xl:w-48 xl:flex-none">
                            <option value="">Semua layanan</option>
                            {services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </Select>
                        {!isOpd && (
                            <Select aria-label="Jalur" value={filters.jalur ?? ''} onChange={(e) => go({ jalur: e.target.value || undefined, page: undefined })} className="min-w-0 flex-1 xl:w-36 xl:flex-none">
                                <option value="">Semua jalur</option>
                                {Object.entries(channels).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </Select>
                        )}
                        <Select
                            aria-label="Urutkan"
                            value={filters.sort ?? 'updated'}
                            onChange={(e) => go({ sort: e.target.value !== 'updated' ? e.target.value : undefined, page: undefined })}
                            className="min-w-0 flex-1 xl:w-44 xl:flex-none"
                        >
                            <option value="updated">Terbaru diperbarui</option>
                            <option value="oldest">Terlama tidak bergerak</option>
                            <option value="newest">Terbaru diajukan</option>
                        </Select>
                    </div>
                </div>

                {renderFilterChips()}
            </div>

            {requests.data.length === 0 ? (
                <Card className="rounded-2xl border border-line shadow-none ring-0">
                    <EmptyState icon={<Inbox />} title={filters.tab === 'tindakan' ? 'Tidak ada yang perlu ditindaklanjuti' : 'Tidak ada permohonan'}>
                        Coba tab lain atau ubah penyaring.
                    </EmptyState>
                </Card>
            ) : isOpd ? (
                /* OPD: kartu lega 3 baris (1 kolom HP, 2 kolom desktop) */
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                        {requests.data.map((r) => <OpdRequestCard key={r.id} r={r} />)}
                    </div>
                    <Pagination page={requests} />
                </div>
            ) : (
                <>
                    {/* Mobile (< lg): Compact Inbox + ketuk buka BottomSheet pratinjau */}
                    <div className="space-y-4 lg:hidden">
                        {renderGroupedCompact((r) => setMobilePreview(r), mobilePreview?.id ?? null)}
                        <Pagination page={requests} />
                    </div>

                    {/* Desktop (≥ lg): Split-View atau mode Daftar ber-header */}
                    {viewMode === 'split' ? (
                        <div className="hidden gap-5 lg:grid lg:grid-cols-[minmax(360px,420px)_minmax(0,1fr)] lg:items-start">
                            <div className="space-y-3">
                                <p className="px-1 text-xs text-muted">
                                    Menampilkan <b className="text-ink">{requests.from}–{requests.to}</b> dari <b className="text-ink">{requests.total}</b> permohonan
                                </p>
                                {renderGroupedCompact((r) => setSelectedId(r.id), selectedReq?.id ?? null)}
                                <Pagination page={requests} />
                            </div>
                            <aside className="sticky top-20 rounded-2xl border border-line bg-white p-5">
                                {selectedReq ? (
                                    <RequestPreviewPanel r={selectedReq} onInquire={(req) => setInquireTarget(req)} />
                                ) : (
                                    <EmptyState icon={<Inbox />} title="Pilih permohonan di sebelah kiri" />
                                )}
                            </aside>
                        </div>
                    ) : (
                        <Card className="hidden rounded-2xl border border-line shadow-none ring-0 lg:block">
                            <div className="grid grid-cols-[auto_minmax(0,1fr)_220px_160px] items-center gap-x-4 border-b border-slate-100 bg-canvas/70 px-5 py-2.5 text-[11px] font-bold uppercase tracking-wide text-muted">
                                <span className="w-10" />
                                <span>Permohonan ({requests.from}–{requests.to} dari {requests.total})</span>
                                <span>Kemajuan & langkah aktif</span>
                                <button
                                    type="button"
                                    onClick={() => go({ sort: filters.sort === 'oldest' ? undefined : 'oldest', page: undefined })}
                                    className="inline-flex items-center justify-end gap-1 hover:text-ink"
                                >
                                    <span>Status & pembaruan</span>
                                    <ArrowUpDown className="size-3" />
                                </button>
                            </div>
                            <div className="divide-y divide-slate-100">
                                {requests.data.map((r) => <RequestRow key={r.id} r={r} showOpd />)}
                            </div>
                            <Pagination page={requests} />
                        </Card>
                    )}
                </>
            )}

            {/* Lembar bawah pratinjau cepat (HP) */}
            {mobilePreview && (
                <BottomSheet
                    open
                    onOpenChange={(o) => !o && setMobilePreview(null)}
                    title={mobilePreview.ticket_no ?? 'Pratinjau permohonan'}
                    description={mobilePreview.opd.name}
                >
                    <RequestPreviewPanel
                        r={mobilePreview}
                        onInquire={(req) => {
                            setMobilePreview(null);
                            setInquireTarget(req);
                        }}
                    />
                </BottomSheet>
            )}

            {/* Lembar bawah Filter & Urutkan khusus HP */}
            <BottomSheet
                open={filterOpen}
                onOpenChange={setFilterOpen}
                title="Saring & urutkan"
                description="Persempit daftar berdasarkan status, layanan, atau urutan waktu."
                footer={
                    <>
                        <Button variant="ghost" onClick={resetFilters}>Reset</Button>
                        <Button onClick={applyFilterSheet}>Terapkan</Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Field label="Status permohonan">
                        <Select value={draftStatus} onChange={(e) => setDraftStatus(e.target.value)}>
                            <option value="">Semua status</option>
                            {Object.entries(statuses).filter(([k]) => k !== 'draft').map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </Select>
                    </Field>
                    <Field label="Jenis layanan">
                        <Select value={draftService} onChange={(e) => setDraftService(e.target.value)}>
                            <option value="">Semua layanan</option>
                            {services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </Select>
                    </Field>
                    <Field label="Urutkan">
                        <Select value={draftSort} onChange={(e) => setDraftSort(e.target.value)}>
                            <option value="updated">Terbaru diperbarui</option>
                            <option value="oldest">Terlama tidak bergerak</option>
                            <option value="newest">Terbaru diajukan</option>
                        </Select>
                    </Field>
                </div>
            </BottomSheet>

            {inquireTarget && (
                <InquiryDialog
                    id={inquireTarget.id}
                    teams={inquireTarget.inquiry_teams ?? []}
                    defaultKind="teguran"
                    defaultTeamId={inquireTarget.active_stages[0]?.team_id ?? null}
                    onClose={() => setInquireTarget(null)}
                />
            )}
        </Shell>
    );
}

function FilterChip({ label, onRemove }: { label: string; onRemove: () => void }) {
    return (
        <button
            type="button"
            onClick={onRemove}
            className="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2.5 py-1 text-[11px] font-semibold text-brand-800 hover:bg-brand-100"
        >
            <span className="max-w-[180px] truncate">{label}</span>
            <X className="size-3" />
        </button>
    );
}
