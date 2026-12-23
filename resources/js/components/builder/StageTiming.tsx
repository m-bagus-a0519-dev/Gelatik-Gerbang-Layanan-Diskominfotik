import { ChoiceGroup } from '@/components/ui/choice-group';
import { Checkbox } from '@/components/ui/form';
import { Switch } from '@/components/ui/switch';
import { afterOf } from '@/lib/flow';
import type { PhaseDef, StageDef } from '@/types';
import { PanelSection } from './PanelSection';

const modes = [
    { value: 'start', label: 'Saat fase dibuka', description: 'Bersamaan dengan verifikasi berkas' },
    { value: 'ver', label: 'Setelah verifikasi', description: 'Bawaan untuk sebagian besar tahap' },
    { value: 'custom', label: 'Setelah tahap tertentu', description: 'Menunggu semua tahap yang dipilih' },
];

/**
 * Bagian "Kapan mulai" di panel tahap: syarat after (@start / ver / tahap tertentu) dan sakelar masa jeda.
 * Daftar after tidak pernah dibiarkan kosong; kosong berarti kembali ke "setelah verifikasi".
 */
export function StageTiming({ phase, stage, isGap, canGap, onSet, onToggleGap }: {
    phase: PhaseDef; stage: StageDef; isGap: boolean; canGap: boolean; onSet: (patch: Partial<StageDef>) => void; onToggleGap: (v: boolean) => void;
}) {
    const after = afterOf(stage);
    const mode = after.includes('@start') ? 'start' : after.length === 1 && after[0] === 'ver' ? 'ver' : 'custom';
    const others = phase.stages.filter((s) => s.key !== stage.key);
    return (
        <PanelSection title="Kapan mulai">
            {isGap ? (
                <p className="text-sm text-slate-600">Berjalan di masa jeda setelah fase ini selesai, sementara OPD menyiapkan fase berikutnya. Tidak menahan fase berikutnya.</p>
            ) : (
                <div className="space-y-2">
                    <ChoiceGroup layout="stack" label="Kapan mulai" value={mode} options={modes}
                        onChange={(v) => onSet({ after: v === 'start' ? ['@start'] : v === 'ver' ? ['ver'] : others[0] ? [others[0].key] : ['ver'] })} />
                    {mode === 'custom' && (
                        <div className="space-y-2 rounded-lg bg-slate-50 p-3">
                            <Checkbox label="Verifikasi berkas" checked={after.includes('ver')} onChange={(v) => onSet({ after: v ? [...after, 'ver'] : after.filter((a) => a !== 'ver').length ? after.filter((a) => a !== 'ver') : ['ver'] })} />
                            {others.map((o) => (
                                <Checkbox key={o.key} label={o.name} checked={after.includes(o.key)}
                                    onChange={(v) => { const n = v ? [...after.filter((a) => a !== 'ver'), o.key] : after.filter((a) => a !== o.key); onSet({ after: n.length ? n : ['ver'] }); }} />
                            ))}
                        </div>
                    )}
                </div>
            )}
            {canGap && (
                <div className="flex items-center justify-between gap-3 pt-1">
                    <span className="text-sm text-slate-700">Jalankan di masa jeda setelah fase</span>
                    <Switch checked={isGap} onCheckedChange={onToggleGap} label="Masa jeda" />
                </div>
            )}
        </PanelSection>
    );
}
