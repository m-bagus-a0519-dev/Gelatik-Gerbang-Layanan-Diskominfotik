import { ExternalLink, Trash2 } from 'lucide-react';
import { PanelHeader, PanelSection } from '@/components/builder/PanelSection';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Select } from '@/components/ui/form';
import type { TeamInfo } from '@/lib/flow';
import { TaskTexts } from './TeamTexts';
import type { FlowBox } from './types';

/** Panel kotak tim: pilih tugas lewat kartu ringkas, tautan kelola tugas (docs/09 poin 6), tulisan tim, dan lanjutan. */
export function TeamBoxPanel({ box, team, teams, toggles, readOnly, onChange, onRemove }: {
    box: FlowBox; team?: TeamInfo; teams: TeamInfo[]; toggles: { value: string; label: string }[]; readOnly: boolean;
    onChange: (patch: Partial<FlowBox>) => void; onRemove?: () => void;
}) {
    const pkg = team?.packages.find((p) => p.code === box.package);
    return (
        <>
            <PanelHeader context="Kotak tim" title={team?.name ?? box.team} />
            <PanelSection title="Tugas tim di posisi ini">
                <div className="space-y-2">
                    {(team?.packages ?? []).map((p) => {
                        const active = box.package === p.code;
                        return (
                            <button
                                key={p.code} type="button" disabled={readOnly}
                                onClick={() => onChange({ package: p.code })}
                                className={`w-full rounded-xl p-3 text-left ring-1 transition ${active ? 'bg-brand-50/60 ring-brand-500' : 'bg-white ring-slate-200 hover:ring-slate-300'}`}
                            >
                                <p className="text-sm font-semibold text-slate-900">{p.name}</p>
                                {p.description && <p className="mt-0.5 line-clamp-2 text-xs text-slate-500">{p.description}</p>}
                                {!!p.outputs.length && <p className="mt-1 text-[11px] text-slate-600">Hasil: {p.outputs.map((o) => o.label).join(', ')}</p>}
                            </button>
                        );
                    })}
                    {(team?.packages ?? []).length === 0 && <p className="text-xs text-amber-700">Tim ini belum punya tugas tim aktif.</p>}
                </div>
                {!readOnly && (
                    <div className="flex flex-wrap gap-3 pt-1 text-xs">
                        {pkg?.id && <a href={`/paket/${pkg.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline">Ubah tugas ini <ExternalLink className="size-3" /></a>}
                        <a href="/paket" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 font-medium text-slate-600 hover:text-brand-700 hover:underline">Buat tugas baru <ExternalLink className="size-3" /></a>
                    </div>
                )}
            </PanelSection>
            <PanelSection title="Yang dibutuhkan tim ini">
                {pkg ? <TaskTexts pkg={pkg} /> : <p className="text-sm text-slate-500">Pilih tugas dulu.</p>}
                <p className="text-xs text-slate-500">Tim ini menerima isian OPD dan kiriman semua tim sebelumnya di jalurnya, lalu memeriksanya sendiri.</p>
            </PanelSection>
            <details className="border-t border-slate-100 px-4 py-3">
                <summary className="cursor-pointer text-sm font-medium text-brand-700">Lanjutan</summary>
                <div className="mt-3 space-y-3">
                    <Field label="Nama langkah" hint="Kosong = nama tugas"><Input value={box.name ?? ''} onChange={(e) => onChange({ name: e.target.value })} /></Field>
                    <Field label="Ganti tim (garis tetap terjaga)">
                        <Select value={box.team ?? ''} onChange={(e) => {
                            const nextTeam = teams.find((t) => t.code === e.target.value);
                            onChange({ team: e.target.value, package: nextTeam?.packages.length === 1 ? nextTeam.packages[0].code : '' });
                        }}>
                            {teams.map((t) => <option key={t.code} value={t.code}>{t.full_name}</option>)}
                        </Select>
                    </Field>
                    {/* Opsional tidak ditawarkan lagi (docs/28 R8); hanya tampil di kotak lama agar bisa dimatikan. */}
                    {box.optional && <Checkbox label="Opsional (versi lama)" description="Matikan supaya langkah ini selalu dijalankan. Bila sesekali tidak perlu, tim cukup menyelesaikannya dengan catatan." checked onChange={(v) => onChange(v ? { optional: true } : { optional: undefined, optional_hint: undefined, optional_field: undefined })} />}
                    {box.optional && <Field label="Kapan dipilih / dilewati" required><Input value={box.optional_hint ?? ''} onChange={(e) => onChange({ optional_hint: e.target.value })} /></Field>}
                    {box.optional && (toggles.length > 0 || box.optional_field) && (
                        <Field label="Mengikuti jawaban OPD" hint="Pilihan awal mengikuti isian ya/tidak di formulir OPD; tim tetap bisa mengubahnya.">
                            <Select value={box.optional_field ?? ''} onChange={(e) => onChange({ optional_field: e.target.value || undefined })}>
                                <option value="">Tidak dikaitkan</option>
                                {toggles.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                                {box.optional_field && !toggles.some((t) => t.value === box.optional_field) && <option value={box.optional_field}>Isian sudah dihapus</option>}
                            </Select>
                        </Field>
                    )}
                    <Field label="Batas tertahan (hari kerja)" hint="Kosong = mengikuti batas layanan"><Input type="number" min={1} max={90} value={box.stall_days ?? ''} onChange={(e) => onChange({ stall_days: Number(e.target.value) || undefined })} /></Field>
                </div>
            </details>
            {!readOnly && onRemove && (
                <div className="border-t border-slate-100 px-4 py-3">
                    <Button variant="ghost" size="sm" className="text-rose-700 hover:bg-rose-50" onClick={onRemove}><Trash2 className="size-3.5" /> Hapus kotak</Button>
                </div>
            )}
        </>
    );
}
