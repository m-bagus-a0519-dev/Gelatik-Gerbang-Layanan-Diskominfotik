import { ACTIVE_STATUSES, type TrackModel, type TrackNode } from '@/lib/track';
import { DOT, cx, cy } from './geometry';

/** Garis antar langkah di bawah titik: hijau bila sumbernya sudah selesai, putus-putus bila otomatis. */
export function TrackEdges({ model, width, height }: { model: TrackModel; width: number; height: number }) {
    const at = new Map(model.nodes.map((n) => [n.key, n]));
    const paths = model.edges.flatMap((e, i) => {
        const a = at.get(e.from);
        const b = at.get(e.to);
        if (!a || !b) return [];
        const x1 = cx(a.col) + DOT / 2;
        const y1 = cy(a.row);
        const x2 = cx(b.col) - DOT / 2;
        const y2 = cy(b.row);
        const mx = (x1 + x2) / 2;
        const done = a.status === 'done';
        // Bila garis melewati kolom di baris yang sama dan melompati titik lain, lengkungkan halus di atas agar tidak menabrak titik tengah.
        const crosses = a.row === b.row && b.col - a.col > 1 && model.nodes.some((n) => n.row === a.row && n.col > a.col && n.col < b.col);
        const d = crosses ? `M${x1} ${y1} Q${mx} ${Math.max(12, y1 - 36)} ${x2} ${y2}` : `M${x1} ${y1} C${mx} ${y1} ${mx} ${y2} ${x2} ${y2}`;
        return [{ id: i, d, done, auto: e.auto, live: isLive(a) }];
    });
    return (
        <svg className="pointer-events-none absolute inset-0" width={width} height={height} aria-hidden>
            {paths.map((p) => (
                <path
                    key={p.id}
                    d={p.d}
                    fill="none"
                    strokeWidth={p.done ? 2.5 : 2}
                    strokeLinecap="round"
                    strokeDasharray={p.auto ? '5 5' : undefined}
                    className={p.done ? 'stroke-emerald-400' : p.live ? 'stroke-brand-300' : 'stroke-slate-300'}
                />
            ))}
        </svg>
    );
}

const isLive = (n: TrackNode) => ACTIVE_STATUSES.includes(n.status);
