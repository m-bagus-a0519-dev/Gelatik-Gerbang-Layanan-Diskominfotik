import { Checkbox } from '@/components/ui/form';
import type { PackageInfo, TeamInfo } from '@/lib/flow';
import type { Analysis, Flow } from './types';

/** Detail permintaan dan syarat satu tugas, apa adanya seperti ditulis timnya. */
export function TaskTexts({ pkg }: { pkg?: PackageInfo }) {
    if (!pkg?.request_detail && !pkg?.requirements) return <p className="text-xs text-slate-500">Tim ini belum menulis detail permintaan atau syarat.</p>;
    return (
        <div className="space-y-1.5 text-sm break-words whitespace-pre-line text-slate-700">
            {pkg.request_detail && <div><p className="text-xs font-semibold text-slate-500">Detail permintaan</p>{pkg.request_detail}</div>}
            {pkg.requirements && <div><p className="text-xs font-semibold text-slate-500">Syarat</p>{pkg.requirements}</div>}
        </div>
    );
}

/**
 * Yang diminta semua tim di alur sesudah satu kotak OPD, untuk dibaca admin website saat memasang pertanyaan (docs/28 R0).
 * Admin mencentang sendiri yang sudah dicocokkan dengan formulir (docs/28 N1); tidak menahan terbit.
 */
export function TeamTexts({ from, flow, analysis, teams, verTeam, onChange }: { from: string; flow: Flow; analysis: Analysis; teams: TeamInfo[]; verTeam?: TeamInfo; onChange?: (flow: Flow) => void }) {
    const matched = flow.matched ?? {};
    const tick = (pkg: PackageInfo, on: boolean) => {
        const { [pkg.code]: _old, ...rest } = matched;
        onChange?.({ ...flow, matched: on ? { ...rest, [pkg.code]: pkg.request_mark! } : rest });
    };
    const after = new Set<string>();
    const todo = [from];
    while (todo.length) {
        const id = todo.pop()!;
        flow.edges.filter((e) => e.from === id && !after.has(e.to)).forEach((e) => { after.add(e.to); todo.push(e.to); });
    }
    const rows: { key: string; team: string; pkg?: PackageInfo }[] = [];
    const add = (team?: TeamInfo, pkg?: PackageInfo) => {
        const key = `${team?.code}/${pkg?.code}`;
        if (team && pkg && !rows.some((r) => r.key === key)) rows.push({ key, team: team.name, pkg });
    };
    // Tim Verifikasi yang memeriksa berkas tidak memilih tugas di kotaknya, jadi semua tugasnya yang bertulisan ditampilkan.
    if (analysis.segments.find((s) => s.source === from)?.checked) {
        verTeam?.packages.filter((p) => p.request_detail || p.requirements).forEach((p) => add(verTeam, p));
    }
    flow.nodes.filter((b) => after.has(b.id) && (b.kind === 'team' || b.kind === 'verif')).forEach((b) => {
        const team = b.kind === 'verif' ? verTeam : teams.find((t) => t.code === b.team);
        add(team, team?.packages.find((p) => p.code === b.package));
    });
    if (!rows.length) return <p className="text-xs text-slate-500">Belum ada tim yang tersambung sesudah kotak ini.</p>;
    return (
        <ul className="space-y-2">
            {rows.map((r) => (
                <li key={r.key} className="rounded-lg bg-sky-50/60 p-2.5 ring-1 ring-sky-100">
                    <p className="mb-1 text-sm font-semibold text-slate-900">{r.team} <span className="text-xs font-normal text-slate-500">· {r.pkg?.name}</span></p>
                    <TaskTexts pkg={r.pkg} />
                    {r.pkg?.asked_by && <p className="mt-2 border-t border-sky-100 pt-2 text-xs text-sky-900">Sudah ditanyakan otomatis lewat formulir "{r.pkg.asked_by}" milik tim. Tidak perlu dibuat lagi.</p>}
                    {onChange && r.pkg?.request_mark && !r.pkg.asked_by && (
                        <div className="mt-2 border-t border-sky-100 pt-2">
                            <Checkbox label="Sudah saya cocokkan" checked={matched[r.pkg.code] === r.pkg.request_mark} onChange={(v) => tick(r.pkg!, v)} />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
