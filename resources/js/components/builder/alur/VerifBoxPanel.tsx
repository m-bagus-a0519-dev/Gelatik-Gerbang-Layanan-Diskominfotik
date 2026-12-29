import { PanelHeader, PanelSection } from '@/components/builder/PanelSection';
import { Button } from '@/components/ui/button';
import { Checkbox, Input } from '@/components/ui/form';
import type { CardComponent } from '@/types';
import { boxTitle, patchBox, type Analysis, type Flow, type FlowBox } from './types';

/**
 * Panel kotak Tim Verifikasi di awal dan akhir bagian (docs/28 A3). Di awal: admin mencentang jawaban OPD yang harus diperiksa
 * dan menulis petunjuknya; keduanya tampil di atas tombol "Berkas lengkap".
 */
export function VerifBoxPanel({ box, flow, analysis, readOnly, onChange, onOpen }: {
    box: FlowBox; flow: Flow; analysis: Analysis; readOnly: boolean; onChange: (f: Flow) => void; onOpen: (id: string) => void;
}) {
    const role = analysis.roles[box.id];
    const source = flow.nodes.find((b) => b.id === analysis.segments.find((s) => s.check === box.id)?.source);
    const components = source?.auto ? [] : (source?.form?.components ?? []);
    const questions = components.filter((c) => c.type !== 'heading' && c.type !== 'info');
    const patch = (key: string, p: Partial<CardComponent>) => source && onChange(patchBox(flow, source.id, {
        form: { ...source.form, components: components.map((c) => (c.key === key ? { ...c, ...p } : c)) },
    }));

    return (
        <>
            <PanelHeader context="Kotak Tim Verifikasi" title={role === 'result' ? 'Kirim hasil akhir' : 'Periksa berkas'} />
            {role === 'result' && <p className="px-4 pb-4 text-sm text-slate-600">Tim Verifikasi memeriksa kiriman semua tim, lalu mengirim hasilnya ke OPD.</p>}
            {role === 'check' && source && (
                <PanelSection title="Yang harus diperiksa">
                    {questions.length ? (
                        <fieldset disabled={readOnly} className="space-y-3">
                            <p className="text-xs text-slate-500">Centang jawaban OPD yang perlu dicek. Daftarnya tampil di atas tombol "Berkas lengkap".</p>
                            {questions.map((c) => (
                                <div key={c.key} className="space-y-1.5">
                                    <Checkbox label={c.label || 'Pertanyaan belum ditulis'} checked={!!c.verify} onChange={(v) => patch(c.key, { verify: v })} />
                                    {c.verify && (
                                        <Input value={c.verify_hint ?? ''} maxLength={500} aria-label={`Petunjuk pemeriksaan: ${c.label}`} placeholder="Petunjuk, mis. ditandatangani kepala dinas"
                                            onChange={(e) => patch(c.key, { verify_hint: e.target.value || null })} />
                                    )}
                                </div>
                            ))}
                        </fieldset>
                    ) : <p className="text-sm text-slate-600">Belum ada pertanyaan untuk OPD yang bisa diperiksa.</p>}
                    <Button size="sm" variant="secondary" onClick={() => onOpen(source.id)}>Buka formulir "{boxTitle(source)}"</Button>
                </PanelSection>
            )}
            {!role && <p className="px-4 pb-4 text-sm text-slate-600">Sambungkan kotak ini. Tepat sesudah OPD mengajukan: memeriksa berkas. Tepat sebelum OPD menerima hasil: mengirim hasil.</p>}
        </>
    );
}
