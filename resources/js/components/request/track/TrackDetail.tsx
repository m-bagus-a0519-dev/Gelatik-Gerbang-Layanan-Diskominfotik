import { Badge } from '@/components/ui/badge';
import { formatDateTime, stageStatus, tc, type Tone } from '@/lib/utils';
import type { TrackModel, TrackNode } from '@/lib/track';

/** Detail satu tahap yang dipilih di progress bar: deskripsi, tim, waktu, dan tahap yang menunggu atau dilanjutkan. */

const statusText: Record<string, string> = {
    waiting: 'Belum giliran. Menunggu langkah sebelumnya selesai.',
    ready: 'Syarat sudah terpenuhi dan siap dikerjakan tim.',
    in_progress: 'Sedang dikerjakan oleh tim.',
    waiting_opd: 'Menunggu OPD melengkapi formulir yang diminta.',
    review: 'Sedang ditinjau ulang setelah ada pertanyaan atau permintaan perbaikan.',
    done: 'Selesai dikerjakan.',
    skipped: 'Tidak diperlukan untuk permohonan ini.',
    stopped: 'Dihentikan. Permohonan tidak lanjut melalui langkah ini.',
};

const kindText = (n: TrackNode, first: boolean) => {
    switch (n.kind) {
        case 'start': return first ? 'Permohonan diajukan OPD dan masuk ke verifikasi berkas.' : 'Bagian ini dibuka setelah bagian sebelumnya selesai.';
        case 'ver': return 'Tim Verifikasi memeriksa kelengkapan berkas sebelum langkah-langkah berikutnya dibuka.';
        case 'kons': return 'Hasil seluruh langkah di bagian ini digabung menjadi hasil akhir.';
        case 'gap': return 'Langkah masa jeda, dikerjakan setelah bagian sebelumnya selesai.';
        default: return n.team ? `Dikerjakan oleh ${n.team}.` : '';
    }
};

export function TrackDetail({ node, model, first }: { node: TrackNode; model: TrackModel; first: boolean }) {
    const label = new Map(model.nodes.map((n) => [n.key, n.label]));
    // Hanya langkah yang benar-benar masih ditunggu; yang sudah selesai atau dilewati tidak disebut lagi.
    const finished = new Set(model.nodes.filter((n) => ['done', 'skipped'].includes(n.status)).map((n) => n.key));
    const waiting = node.status !== 'waiting' ? [] : model.edges.filter((e) => e.to === node.key && !e.auto && !finished.has(e.from)).map((e) => label.get(e.from)).filter(Boolean);
    const next = model.edges.filter((e) => e.from === node.key && !e.auto).map((e) => label.get(e.to)).filter(Boolean);
    const st = stageStatus[node.status];
    const s = node.stage;

    return (
        <div className="grid gap-4 border-t border-slate-100 bg-slate-50/60 p-5 md:grid-cols-[minmax(0,1fr)_260px]">
            <div className="min-w-0 space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                    <h4 className="font-semibold text-slate-900">{node.label}</h4>
                    {st && <Badge tone={st.tone as Tone} dot>{st.label}</Badge>}
                    {node.team && <span className="flex items-center gap-1.5 text-xs text-slate-600"><span className={`size-2 rounded-full ${tc(node.teamColor).dot}`} />{node.team}</span>}
                </div>
                <p className="text-sm text-slate-700">{kindText(node, first)}</p>
                <p className="text-sm text-slate-500">{statusText[node.status] ?? ''}</p>
                {s?.package && <p className="text-xs text-slate-500">Tugas tim: {s.package}</p>}
                {s?.notice && <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">{s.notice}</p>}
                {s?.handover_note && <p className="rounded-lg bg-white px-3 py-2 text-xs text-slate-700 ring-1 ring-slate-200">Catatan serah terima: {s.handover_note}</p>}
            </div>
            <dl className="space-y-3 text-sm">
                <div><dt className="text-xs text-slate-500">Mulai</dt><dd className="font-medium text-slate-800">{formatDateTime(s?.started_at)}</dd></div>
                <div><dt className="text-xs text-slate-500">Selesai</dt><dd className="font-medium text-slate-800">{formatDateTime(s?.completed_at)}</dd></div>
                {s?.assignee && <div><dt className="text-xs text-slate-500">Penanggung jawab</dt><dd className="font-medium text-slate-800">{s.assignee}</dd></div>}
                {waiting.length > 0 && <div><dt className="text-xs text-slate-500">Menunggu</dt><dd className="text-slate-700">{waiting.join(', ')}</dd></div>}
                {next.length > 0 && <div><dt className="text-xs text-slate-500">Lanjut ke</dt><dd className="text-slate-700">{next.join(', ')}</dd></div>}
            </dl>
        </div>
    );
}
