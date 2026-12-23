import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input, Select, Textarea } from '@/components/ui/form';
import { flowFeature } from '@/lib/flow';
import type { Definition, PhaseDef } from '@/types';
import { PanelHeader, PanelSection } from './PanelSection';

/** Panel pengaturan fase: cara dibuka, titik tunggu, penutupan, hasil resmi, dan otomasi inventaris (pilihan dari config). */
export function PhasePanel({ def, phaseKey, verCards, inventoryStatuses, readOnly, onChange, onAddStage, onDelete }: {
    def: Definition; phaseKey: string; verCards: { id: number; title: string; description?: string | null }[]; inventoryStatuses: string[]; readOnly?: boolean;
    onChange: (d: Definition) => void; onAddStage: () => void; onDelete: () => void;
}) {
    const pi = def.phases.findIndex((p) => p.key === phaseKey);
    const phase = def.phases[pi];
    if (!phase) return null;
    const set = (patch: Partial<PhaseDef>) => onChange({ ...def, phases: def.phases.map((p, i) => (i === pi ? { ...p, ...patch } : p)) });
    return (
        <div>
            <PanelHeader context={`Fase ${pi + 1} dari ${def.phases.length}`} title={phase.name} />
            <fieldset disabled={readOnly}>
                <PanelSection title="Fase">
                    <Field label="Nama fase"><Input value={phase.name} onChange={(e) => set({ name: e.target.value })} /></Field>
                    <Field label="Cara fase dibuka">
                        <Select value={phase.opened_by} disabled={pi === 0} onChange={(e) => set({ opened_by: e.target.value as PhaseDef['opened_by'] })}>
                            {pi === 0 && <option value="submission">Dibuka oleh pengajuan OPD</option>}
                            <option value="opd">Dibuka OPD lewat kartu</option>
                            <option value="auto">Otomatis bila fase sebelumnya lulus</option>
                        </Select>
                    </Field>
                    {phase.opened_by === 'opd' && (
                        <>
                            <Field label="Judul kartu pembuka" required><Input value={phase.opening_card?.title ?? ''} onChange={(e) => set({ opening_card: { ...phase.opening_card, title: e.target.value } })} placeholder="Ajukan serah terima" /></Field>
                            <Field label="Penjelasan untuk OPD"><Textarea rows={2} value={phase.opening_card?.description ?? ''} onChange={(e) => set({ opening_card: { ...phase.opening_card, description: e.target.value } })} /></Field>
                        </>
                    )}
                </PanelSection>
                <PanelSection title="Isian yang diminta ke OPD">
                    <p className="text-xs text-slate-500">
                        {(phase.service_cards ?? []).length} kartu layanan. Susun di tampilan <span className="font-medium">Kartu layanan</span> (tombol di atas diagram).
                    </p>
                    {/* Bentuk lama: kartu paket Tim Verifikasi yang dipilih per fase. Tetap bisa dilepas; kartu baru lewat kartu layanan. */}
                    {(phase.ver_cards ?? []).length > 0 && verCards.filter((c) => phase.ver_cards!.includes(c.id)).map((c) => (
                        <Checkbox key={c.id} label={`${c.title} (bentuk lama)`} description="Kartu paket Tim Verifikasi. Ganti dengan kartu layanan lalu lepas centangnya." checked
                            onChange={() => set({ ver_cards: (phase.ver_cards ?? []).filter((x) => x !== c.id) })} />
                    ))}
                </PanelSection>
                {phase.opened_by === 'opd' && flowFeature('pengingat_titik_tunggu') && (
                    <PanelSection title="Titik tunggu">
                        <p className="text-xs text-slate-500">Selama OPD belum membuka fase ini: pengingat ke OPD, lalu Tim Verifikasi diberi tahu setelah batas waktu agar bisa menutup "tidak dilanjutkan".</p>
                        <div className="grid grid-cols-2 gap-2">
                            <Field label="Ingatkan tiap (hari)"><Input type="number" min={0} value={phase.wait?.remind_days ?? ''} placeholder="14"
                                onChange={(e) => set({ wait: { ...phase.wait, remind_days: e.target.value === '' ? undefined : Number(e.target.value) } })} /></Field>
                            <Field label="Batas waktu (hari)"><Input type="number" min={0} value={phase.wait?.deadline_days ?? ''} placeholder="90"
                                onChange={(e) => set({ wait: { ...phase.wait, deadline_days: e.target.value === '' ? undefined : Number(e.target.value) } })} /></Field>
                        </div>
                    </PanelSection>
                )}
                <PanelSection title="Akhir fase">
                    <Field label="Penutupan fase" hint={phase.closing === 'team' ? 'Fase selesai begitu tahap tim selesai; pesan tim untuk OPD menjadi isi hasil.' : 'Tim Verifikasi menyusun dan mengirim hasil resmi.'}>
                        <Select value={phase.closing ?? 'verification'} onChange={(e) => set({ closing: e.target.value === 'team' ? 'team' : undefined })}>
                            <option value="verification">Konsolidasi oleh Tim Verifikasi</option>
                            <option value="team">Ditutup oleh tim (tanpa dokumen resmi)</option>
                        </Select>
                    </Field>
                    <Field label="Nama hasil resmi"><Input value={phase.result_label ?? ''} onChange={(e) => set({ result_label: e.target.value })} placeholder="Surat pertimbangan teknis" /></Field>
                    <Field label="Aksi otomatis ke Inventaris SPBE" hint="Berjalan bila sakelar aksi inventaris aktif.">
                        <Select value={phase.on_complete?.inventory_status ?? ''} onChange={(e) => set({ on_complete: e.target.value ? { inventory_status: e.target.value } : undefined })}>
                            <option value="">Tidak ada</option>
                            {inventoryStatuses.map((s) => <option key={s}>{s}</option>)}
                        </Select>
                    </Field>
                </PanelSection>
                {!readOnly && (
                    <div className="flex justify-between border-t border-slate-100 px-4 py-3">
                        <Button size="sm" variant="soft" onClick={onAddStage}><Plus /> Tambah tahap</Button>
                        {def.phases.length > 1 && <Button variant="ghost" size="sm" className="text-rose-600 hover:bg-rose-50" onClick={onDelete}><Trash2 /> Hapus fase</Button>}
                    </div>
                )}
            </fieldset>
        </div>
    );
}
