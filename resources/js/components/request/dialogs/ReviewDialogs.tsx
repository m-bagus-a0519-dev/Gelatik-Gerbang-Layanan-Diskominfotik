import { useForm } from '@inertiajs/react';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Select, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ActionOf, StageData } from '../types';
import { AnswerPicker } from './AnswerPicker';
import { emptyOutputs, OutputFields } from './OutputFields';

/** Dialog pengembalian: mengembalikan bahan ke OPD atau tim sebelumnya, dan menjawabnya (dengan kiriman pengganti bila perlu). */

export function SendBackDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'send_back'>; onClose: () => void }) {
    const form = useForm<{ target: string; note: string; fields: string[] }>({ target: action.targets[0]?.key ?? '', note: '', fields: [] });
    const asks = (key: string) => !!action.targets.find((t) => t.key === key)?.asks_opd;
    return (
        <FormDialog onClose={onClose} title="Kembalikan bahan yang belum sesuai" description="Tujuannya menerima catatan Anda dan mengirim data yang benar."
            submitLabel="Kembalikan" processing={form.processing} disabled={!form.data.note.trim()}
            onSubmit={() => form.post(`/tahap/${stage.id}/send-back`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Kembalikan ke" error={(form.errors as Record<string, string>).target ?? (form.errors as Record<string, string>).stage}>
                    <Select value={form.data.target} onChange={(e) => form.setData({ ...form.data, target: e.target.value, fields: asks(e.target.value) ? form.data.fields : [] })}>
                        {action.targets.map((t) => <option key={t.key} value={t.key}>{t.name} — {t.team}</option>)}
                    </Select>
                </Field>
                <Field label="Apa yang belum sesuai, dan data apa yang diminta?" required error={form.errors.note}><Textarea rows={4} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                {asks(form.data.target) && <AnswerPicker fields={action.fields} value={form.data.fields} onChange={(v) => form.setData('fields', v)} error={form.errors.fields} />}
            </div>
        </FormDialog>
    );
}

const decisions = [
    { value: 'invalid', label: 'Masalah tidak valid', description: 'Tim yang mengembalikan melanjutkan pekerjaannya.' },
    { value: 'fixed', label: 'Valid, diperbaiki sendiri', description: 'Kirim penggantinya di bawah bila ada; tim yang mengembalikan melanjutkan.' },
    { value: 'need_opd', label: 'Valid, perlu data dari OPD', description: 'OPD menerima formulir klarifikasi; Anda menunggu jawabannya.' },
];

export function ReviewDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'resolve_review'>; onClose: () => void }) {
    const form = useForm({ decision: 'fixed', note: '', ...emptyOutputs() });
    const replace = form.data.decision === 'fixed' && !!action.outputs?.length;
    return (
        <FormDialog onClose={onClose} title="Jawab pengembalian" description={stage.review ? `Dari ${stage.review.from}: ${stage.review.note}` : undefined}
            submitLabel="Kirim jawaban" processing={form.processing} disabled={!form.data.note.trim()}
            onSubmit={() => {
                form.transform((d) => (replace ? d : { ...d, ...emptyOutputs() }));
                form.post(`/tahap/${stage.id}/resolve-review`, { forceFormData: true, preserveScroll: true, onSuccess: onClose });
            }}>
            <div className="space-y-4">
                <ChoiceGroup layout="stack" label="Keputusan" value={form.data.decision} onChange={(v) => form.setData('decision', v)} options={decisions} />
                {replace && (
                    <OutputFields title="Kiriman pengganti (isi yang berubah saja)" outputs={action.outputs!} value={form.data} errors={form.errors as Record<string, string>} onChange={(patch) => form.setData({ ...form.data, ...patch })} />
                )}
                <Field label={form.data.decision === 'need_opd' ? 'Pertanyaan untuk OPD' : 'Jawaban untuk tim'} required>
                    <Textarea value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </Field>
            </div>
        </FormDialog>
    );
}
