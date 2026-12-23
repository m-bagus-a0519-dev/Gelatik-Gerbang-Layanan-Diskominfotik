import { useForm } from '@inertiajs/react';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Select, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ActionOf, StageData } from '../types';

/** Dialog tinjau ulang: mengembalikan masalah ke tahap sebelumnya, dan menjawab tinjauan ulang. */

export function SendBackDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'send_back'>; onClose: () => void }) {
    const form = useForm({ target: action.targets[0]?.key ?? '', note: '' });
    return (
        <FormDialog onClose={onClose} title="Kembalikan ke langkah sebelumnya" description="Tim sebelumnya memutuskan: masalah tidak valid, diperbaiki sendiri, atau perlu data dari OPD."
            submitLabel="Kirim untuk ditinjau" processing={form.processing} disabled={!form.data.note.trim()}
            onSubmit={() => form.post(`/tahap/${stage.id}/send-back`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Langkah tujuan">
                    <Select value={form.data.target} onChange={(e) => form.setData('target', e.target.value)}>
                        {action.targets.map((t) => <option key={t.key} value={t.key}>{t.name} — {t.team}</option>)}
                    </Select>
                </Field>
                <Field label="Masalah yang ditemukan" required><Textarea rows={4} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            </div>
        </FormDialog>
    );
}

const decisions = [
    { value: 'invalid', label: 'Masalah tidak valid', description: 'Tim yang mengembalikan melanjutkan pekerjaannya.' },
    { value: 'fixed', label: 'Valid, diperbaiki sendiri', description: 'Anda sudah memperbaiki; tim yang mengembalikan melanjutkan.' },
    { value: 'need_opd', label: 'Valid, perlu data dari OPD', description: 'OPD menerima formulir klarifikasi; Anda menunggu jawabannya.' },
];

export function ReviewDialog({ stage, onClose }: { stage: StageData; onClose: () => void }) {
    const form = useForm({ decision: 'fixed', note: '' });
    return (
        <FormDialog onClose={onClose} title="Jawab tinjauan ulang" description={stage.review ? `Dari ${stage.review.from}: ${stage.review.note}` : undefined}
            submitLabel="Kirim jawaban" processing={form.processing} disabled={!form.data.note.trim()}
            onSubmit={() => form.post(`/tahap/${stage.id}/resolve-review`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <ChoiceGroup layout="stack" label="Keputusan" value={form.data.decision} onChange={(v) => form.setData('decision', v)} options={decisions} />
                <Field label={form.data.decision === 'need_opd' ? 'Pertanyaan untuk OPD' : 'Jawaban untuk tim'} required>
                    <Textarea value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </Field>
            </div>
        </FormDialog>
    );
}
