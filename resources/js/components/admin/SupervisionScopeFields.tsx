import { ChoiceGroup } from '@/components/ui/choice-group';
import { Checkbox } from '@/components/ui/form';

/**
 * Isian Lingkup pengawasan di formulir akun Pegawai (admin/pengguna):
 * Tidak ada, Semua tim, atau pilih bidang dan/atau tim tertentu.
 */

export type SupervisionMode = 'none' | 'all' | 'custom';

interface Props {
    mode: SupervisionMode;
    bidangs: string[];
    teamIds: number[];
    allBidangs: string[];
    teams: { id: number; name: string; full_name: string; bidang?: string | null }[];
    onModeChange: (mode: SupervisionMode) => void;
    onBidangsChange: (bidangs: string[]) => void;
    onTeamIdsChange: (teamIds: number[]) => void;
}

const modeOptions = [
    { value: 'none', label: 'Tidak ada', description: 'Hanya melihat tim keanggotaannya.' },
    { value: 'all', label: 'Semua tim', description: 'Melihat dan menegur semua tim (termasuk tim baru).' },
    { value: 'custom', label: 'Pilih bidang / tim', description: 'Pilih satu atau lebih bidang dan/atau tim tertentu.' },
];

export function SupervisionScopeFields({ mode, bidangs, teamIds, allBidangs, teams, onModeChange, onBidangsChange, onTeamIdsChange }: Props) {
    const toggleBidang = (b: string) => onBidangsChange(bidangs.includes(b) ? bidangs.filter((x) => x !== b) : [...bidangs, b]);
    const toggleTeam = (id: number) => onTeamIdsChange(teamIds.includes(id) ? teamIds.filter((x) => x !== id) : [...teamIds, id]);

    return (
        <div className="space-y-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200/80 sm:col-span-2">
            <div>
                <p className="text-sm font-medium text-slate-800">Lingkup pengawasan</p>
                <p className="text-xs text-slate-500">Kemampuan tambahan untuk melihat dan menegur tim dalam lingkup tanpa memberi hak mengerjakan langkah atau mengelola portal.</p>
            </div>
            <ChoiceGroup layout="grid" value={mode} onChange={(v) => onModeChange(v as SupervisionMode)} options={modeOptions} />
            {mode === 'custom' && (
                <div className="grid gap-4 pt-1 sm:grid-cols-2">
                    <div>
                        <p className="mb-2 text-xs font-semibold text-slate-600">Per bidang (mencakup seluruh tim & sub-tim di bidang itu)</p>
                        {allBidangs.length ? (
                            <div className="space-y-1.5">
                                {allBidangs.map((b) => (
                                    <Checkbox key={b} checked={bidangs.includes(b)} onChange={() => toggleBidang(b)} label={`Bidang ${b}`} />
                                ))}
                            </div>
                        ) : (
                            <p className="text-xs text-slate-400">Belum ada bidang diisi pada halaman Tim.</p>
                        )}
                    </div>
                    <div>
                        <p className="mb-2 text-xs font-semibold text-slate-600">Per tim (otomatis mencakup sub-timnya)</p>
                        <div className="max-h-40 space-y-1.5 overflow-y-auto pr-1">
                            {teams.map((t) => (
                                <Checkbox key={t.id} checked={teamIds.includes(t.id)} onChange={() => toggleTeam(t.id)} label={t.full_name} />
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
