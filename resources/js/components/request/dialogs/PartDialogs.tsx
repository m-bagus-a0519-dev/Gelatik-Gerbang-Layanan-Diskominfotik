import { router, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { formatDateTime } from '@/lib/utils';
import type { Person, StageData, WorkPart } from '../types';
import { OutputFields } from './OutputFields';

/** Dialog bagian sub-tim: selesaikan bagian (dengan Simpan draf), lewati (koordinator), dan tunjuk orang (koordinator). */

export function CompletePartDialog({ stage, part, onClose }: { stage: StageData; part: WorkPart; onClose: () => void }) {
    const d = part.draft;
    const form = useForm({ note: d?.note ?? '', outputs: {} as Record<string, File>, output_links: { ...(d?.links ?? {}) } as Record<string, string> });
    const url = `/tahap/${stage.id}`;
    const missing = part.outputs.some((o) => o.required && !form.data.outputs[o.key] && !form.data.output_links[o.key]);
    const saveDraft = () => router.post(`${url}/draf`, { part: part.key, note: form.data.note, links: form.data.output_links }, { preserveScroll: true });
    const notDesignated = part.designated.length > 0 && !part.i_am_designated;
    return (
        <FormDialog onClose={onClose} title={`Selesaikan bagian "${part.name}"`} description={`${part.team}. Tugas "${stage.name}" selesai otomatis bila semua bagian selesai.`}
            submitLabel="Tandai bagian selesai" disabled={missing} processing={form.processing}
            extra={<Button variant="secondary" onClick={saveDraft} disabled={form.processing}><Save /> Simpan draf</Button>}
            onSubmit={() => form.post(`${url}/bagian/${part.key}/selesai`, { forceFormData: true, preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                {notDesignated && <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Bagian ini ditunjuk kepada {part.designated.map((p) => p.name).join(', ')}. Anda tetap boleh menyelesaikannya; riwayat mencatat penunjukannya.</p>}
                {d?.saved_at && <p className="text-xs text-slate-500">Draf terakhir disimpan {formatDateTime(d.saved_at)}{d.saved_by ? ` oleh ${d.saved_by}` : ''}. Berkas perlu diunggah ulang.</p>}
                {part.outputs.length > 0 && (
                    <OutputFields outputs={part.outputs} files={form.data.outputs} links={form.data.output_links} errors={form.errors as Record<string, string>}
                        onFile={(k, f) => form.setData('outputs', f ? { ...form.data.outputs, [k]: f } : Object.fromEntries(Object.entries(form.data.outputs).filter(([x]) => x !== k)))}
                        onLink={(k, v) => form.setData('output_links', { ...form.data.output_links, [k]: v })} />
                )}
                <Field label="Catatan bagian (internal)" error={(form.errors as Record<string, string>).part}><Textarea value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            </div>
        </FormDialog>
    );
}

export function SkipPartDialog({ stage, part, onClose }: { stage: StageData; part: WorkPart; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <FormDialog onClose={onClose} title={`Lewati bagian "${part.name}"`} description="Hanya untuk permohonan ini. Hasil kerja bagian ini tidak lagi wajib." submitLabel="Lewati bagian" danger
            disabled={!form.data.reason.trim()} processing={form.processing}
            onSubmit={() => form.post(`/tahap/${stage.id}/bagian/${part.key}/lewati`, { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Alasan" required error={(form.errors as Record<string, string>).reason ?? (form.errors as Record<string, string>).part}>
                <Textarea value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
            </Field>
        </FormDialog>
    );
}

/** Menunjuk satu orang atau lebih. Penunjukan hanya penanda; anggota lain tetap bisa mengerjakan. Daftar kosong = hapus penunjukan. */
export function DesignateDialog({ stage, partKey, title, current, candidates, onClose }: {
    stage: StageData; partKey: string | null; title: string; current: Person[]; candidates: Person[]; onClose: () => void;
}) {
    const form = useForm({ part: partKey, user_ids: current.map((p) => p.id) });
    const toggle = (id: number, on: boolean) => form.setData('user_ids', on ? [...form.data.user_ids, id] : form.data.user_ids.filter((x) => x !== id));
    return (
        <FormDialog onClose={onClose} title={title} description="Penunjukan hanya penanda. Yang ditunjuk diberi tahu, tetapi anggota lain tetap boleh menyelesaikan." submitLabel="Simpan penunjukan" processing={form.processing}
            onSubmit={() => form.post(`/tahap/${stage.id}/tunjuk`, { preserveScroll: true, onSuccess: onClose })}>
            {candidates.length === 0 ? <p className="text-sm text-slate-500">Belum ada anggota aktif yang bisa ditunjuk.</p> : (
                <div className="space-y-2">
                    {candidates.map((c) => <Checkbox key={c.id} label={c.name} checked={form.data.user_ids.includes(c.id)} onChange={(v) => toggle(c.id, v)} />)}
                    {(form.errors as Record<string, string>).user_ids && <p className="text-xs font-medium text-rose-600">{(form.errors as Record<string, string>).user_ids}</p>}
                </div>
            )}
        </FormDialog>
    );
}
