import type { NextRequirement } from '../types';

/** Syarat tim berikutnya di dialog selesai (docs/28 R4). Kewajiban mengirim diperiksa server (App\Workflow\Handover). */
export function NextRequirements({ next, error }: { next?: NextRequirement[]; error?: string }) {
    if (!next?.length) return null;
    return (
        <section className="space-y-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-950 ring-1 ring-amber-200">
            <p className="text-xs font-semibold">Syarat tim berikutnya</p>
            {next.map((n) => (
                <div key={n.name}>
                    <p className="font-medium">{n.name} ({n.team})</p>
                    <p className="break-words whitespace-pre-line">{n.requirements}</p>
                </div>
            ))}
            <p className="text-xs">Kirim berkas, tautan, atau tulisan. Bila ada yang tidak tersedia, jelaskan di catatan.</p>
            {error && <p role="alert" className="font-medium text-rose-700">{error}</p>}
        </section>
    );
}
