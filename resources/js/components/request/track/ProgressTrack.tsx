import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useMemo, useRef, useState, type ReactNode } from 'react';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Button } from '@/components/ui/button';
import { ACTIVE_STATUSES, buildTrack, type TrackModel } from '@/lib/track';
import type { Definition } from '@/types';
import type { StageData } from '../types';
import { MobileTrack } from './MobileTrack';
import { TrackDetail } from './TrackDetail';
import { TrackEdges } from './TrackEdges';
import { TrackNodeDot } from './TrackNodeDot';
import { COL_W, LABEL_W, TOP, cx, sizeOf } from './geometry';

/**
 * Progress bar permohonan (docs/17 §2):
 * - Desktop (≥768px): diagram alur horizontal + panel detail di bawahnya.
 * - Mobile (<768px): linimasa vertikal `MobileTrack`; ketuk kartu membuka BottomSheet rincian
 *   lengkap dengan tombol Sebelumnya/Berikutnya tanpa menggeser posisi gulir linimasa.
 */

const legend = [
    ['bg-emerald-500', 'Selesai'],
    ['bg-brand-700', 'Dikerjakan'],
    ['bg-violet-500', 'Siap'],
    ['bg-amber-400', 'Menunggu OPD'],
    ['bg-rose-500', 'Ditinjau ulang'],
    ['bg-white ring-1 ring-slate-300', 'Belum mulai'],
];

/** `extra(key)`: isi tambahan di bawah rincian titik terpilih (keputusan UI/UX 16 Des). */
export function ProgressTrack({
    definition,
    stages,
    closed,
    extra,
    teamNames,
}: {
    definition: Definition;
    stages: StageData[];
    closed: boolean;
    teamNames?: Record<string, string>;
    extra?: (stageKey: string) => ReactNode;
}) {
    const detailRef = useRef<HTMLDivElement>(null);
    const model = useMemo(() => buildTrack(definition, stages, teamNames), [definition, stages, teamNames]);
    const [picked, setPicked] = useState<string | null>(null);
    const [mobileSheetKey, setMobileSheetKey] = useState<string | null>(null);

    const fallback = defaultKey(model, closed);
    const sel = model.nodes.find((n) => n.key === (picked ?? fallback)) ?? model.nodes[0];
    const sheetIdx = mobileSheetKey ? model.nodes.findIndex((n) => n.key === mobileSheetKey) : -1;
    const sheetNode = sheetIdx >= 0 ? model.nodes[sheetIdx] : null;
    const prevNode = sheetIdx > 0 ? model.nodes[sheetIdx - 1] : null;
    const nextNode = sheetIdx >= 0 && sheetIdx < model.nodes.length - 1 ? model.nodes[sheetIdx + 1] : null;

    const size = sizeOf(model);
    const parallel = parallelCounts(model);
    // Semua langkah yang sedang berjalan. Titik hasil memakai nama hasilnya sebagai keterangan, jadi pelaksananya diambil dari langkahnya.
    const current = model.nodes.filter((n) => n.kind !== 'start' && ACTIVE_STATUSES.includes(n.status))
        .map((n) => ({ label: n.label, team: n.kind === 'kons' ? (n.stage?.team.name ?? 'Tim Verifikasi') : n.team }));
    let seq = 0;

    return (
        <section className="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200 shadow-soft">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">Perjalanan permohonan</h3>
                    <p className="text-xs text-slate-500">
                        {current.length > 0 && !closed
                            ? `Sekarang: ${new Intl.ListFormat('id').format(current.map((n) => `${n.label}${n.team ? ` di ${n.team}` : ''}`))}`
                            : closed
                                ? 'Permohonan sudah ditutup'
                                : 'Belum ada langkah yang berjalan'}
                    </p>
                </div>
                <ul className="hidden flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500 md:flex">
                    {legend.map(([c, l]) => (
                        <li key={l} className="flex items-center gap-1.5">
                            <span className={`size-2.5 rounded-full ${c}`} />
                            {l}
                        </li>
                    ))}
                </ul>
            </header>

            {/* HP (<768px): linimasa vertikal; ketuk kartu membuka BottomSheet tanpa scroll lompat ke bawah */}
            <MobileTrack
                model={model}
                selectedKey={mobileSheetKey ?? sel?.key}
                onSelect={(key) => {
                    setPicked(key);
                    setMobileSheetKey(key);
                }}
            />

            {/* Desktop (≥768px): diagram alur horizontal lengkap */}
            <div className="hidden overflow-x-auto scrollbar-thin md:block">
                <div className="relative mx-auto" style={{ width: size.w, height: size.h, minWidth: '100%' }}>
                    {model.phases.map((ph, i) => (
                        <div
                            key={ph.key}
                            className="absolute top-0 border-t-2 border-brand-200 pt-1.5 text-[11px] font-semibold uppercase tracking-wide text-brand-700"
                            style={{ left: cx(ph.fromCol) - LABEL_W / 2, width: (ph.toCol - ph.fromCol) * COL_W + LABEL_W - 16 }}
                        >
                            {model.phases.length > 1 ? `Bagian ${i + 1} · ${ph.name}` : ph.name}
                        </div>
                    ))}
                    {[...parallel].map(([col, n]) => (
                        <div key={col} className="absolute text-center text-[11px] font-medium text-slate-400" style={{ left: cx(col) - LABEL_W / 2, width: LABEL_W, top: TOP - 22 }}>
                            paralel × {n}
                        </div>
                    ))}
                    <TrackEdges model={model} width={size.w} height={size.h} />
                    {model.nodes.map((n) => {
                        const showSeq = n.kind === 'team' || n.kind === 'gap';
                        if (showSeq) seq += 1;
                        return (
                            <TrackNodeDot
                                key={n.key}
                                node={n}
                                index={seq}
                                selected={sel?.key === n.key}
                                onSelect={() => {
                                    setPicked(n.key);
                                    requestAnimationFrame(() => detailRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
                                }}
                            />
                        );
                    })}
                </div>
            </div>

            {/* Rincian inline khusus desktop (di HP tampil lewat BottomSheet) */}
            <div ref={detailRef} aria-live="polite" className="hidden md:block">
                {sel && <TrackDetail node={sel} model={model} first={sel.kind === 'start' && sel.phase === definition.phases[0]?.key} />}
                {sel && extra && extra(sel.key)}
            </div>

            {/* BottomSheet detail langkah khusus HP */}
            {sheetNode && (
                <BottomSheet
                    open
                    onOpenChange={(o) => !o && setMobileSheetKey(null)}
                    title={sheetNode.label}
                    description={sheetNode.team ? `Pelaksana: ${sheetNode.team}` : `Langkah ${sheetIdx + 1} dari ${model.nodes.length}`}
                    footer={
                        <div className="flex w-full items-center justify-between gap-2">
                            <Button
                                variant="secondary"
                                size="sm"
                                className="min-h-[40px] flex-1"
                                disabled={!prevNode}
                                onClick={() => prevNode && (setPicked(prevNode.key), setMobileSheetKey(prevNode.key))}
                            >
                                <ChevronLeft className="size-4" /> Sebelumnya
                            </Button>
                            <Button
                                variant="secondary"
                                size="sm"
                                className="min-h-[40px] flex-1"
                                disabled={!nextNode}
                                onClick={() => nextNode && (setPicked(nextNode.key), setMobileSheetKey(nextNode.key))}
                            >
                                Berikutnya <ChevronRight className="size-4" />
                            </Button>
                        </div>
                    }
                >
                    <div className="-mx-5 -my-4">
                        <TrackDetail node={sheetNode} model={model} first={sheetNode.kind === 'start' && sheetNode.phase === definition.phases[0]?.key} />
                        {extra && extra(sheetNode.key)}
                    </div>
                </BottomSheet>
            )}
        </section>
    );
}

/** Langkah yang dipilih saat halaman dibuka: yang sedang berjalan, atau yang terakhir selesai. */
function defaultKey(m: TrackModel, closed: boolean): string | undefined {
    const active = !closed ? m.nodes.find((n) => ACTIVE_STATUSES.includes(n.status)) : undefined;
    return (active ?? [...m.nodes].reverse().find((n) => n.status === 'done') ?? m.nodes[0])?.key;
}

/** Kolom yang memuat lebih dari satu langkah sejenis (paralel) dan jumlahnya. */
function parallelCounts(m: TrackModel): Map<number, number> {
    const counts = new Map<number, number>();
    m.nodes.filter((n) => n.kind === 'team').forEach((n) => counts.set(n.col, (counts.get(n.col) ?? 0) + 1));
    return new Map([...counts].filter(([, n]) => n > 1));
}
