import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/form';
import type { TeamInfo } from '@/lib/flow';
import { VERIF, type Flow } from './types';

/** Langkah 2: tim yang terlibat. Tim Verifikasi selalu tersedia; tim yang sudah punya kotak tidak bisa dilepas dulu. */
export function TeamStep({ flow, teams, readOnly, onChange }: { flow: Flow; teams: TeamInfo[]; readOnly: boolean; onChange: (codes: string[]) => void }) {
    const chosen = flow.teams ?? [VERIF];
    const used = new Set(flow.nodes.map((b) => (b.kind === 'verif' ? VERIF : b.team)));
    const rows = [
        { code: VERIF, name: 'Tim Verifikasi', note: 'Memeriksa berkas di awal dan mengirim hasil di akhir. Wajib ada.', always: true },
        ...teams.map((t) => ({
            code: t.code, name: t.full_name, always: false,
            note: `${t.packages.length} tugas tim · ${t.admins ? `${t.admins} anggota` : 'belum punya anggota'}`,
        })),
    ];
    const selectedCount = rows.filter((r) => chosen.includes(r.code) || used.has(r.code)).length;
    return (
        <div className="max-w-3xl space-y-4">
            <div>
                <h2 className="text-lg font-semibold text-slate-900">Tim apa saja yang terlibat?</h2>
                <p className="text-sm text-slate-500">Pilih tim yang mengerjakan layanan ini. Tim Verifikasi selalu tersedia di daftar, tapi Anda sendiri yang menaruhnya di alur bila perlu.</p>
            </div>
            <fieldset disabled={readOnly} className="grid gap-3 rounded-2xl bg-white p-5 ring-1 ring-slate-200 sm:grid-cols-2">
                {rows.map((r) => {
                    const isChecked = chosen.includes(r.code) || used.has(r.code);
                    return (
                        <div key={r.code} className={`rounded-xl p-3 ring-1 ${isChecked ? 'bg-brand-50/40 ring-brand-300' : 'bg-white ring-slate-200'}`}>
                            <div className="flex items-start justify-between gap-2">
                                <Checkbox
                                    label={r.name}
                                    description={used.has(r.code) ? `${r.note} · sudah dipakai di alur` : r.note}
                                    checked={isChecked}
                                    onChange={(v) => !used.has(r.code) && onChange(v ? [...chosen, r.code] : chosen.filter((c) => c !== r.code))}
                                />
                                {r.always && <Badge tone="slate">Selalu tersedia</Badge>}
                            </div>
                        </div>
                    );
                })}
            </fieldset>
            <p className="text-xs text-slate-500">{selectedCount} tim dipilih. Tim yang sama boleh dipakai lebih dari sekali di alur.</p>
        </div>
    );
}
