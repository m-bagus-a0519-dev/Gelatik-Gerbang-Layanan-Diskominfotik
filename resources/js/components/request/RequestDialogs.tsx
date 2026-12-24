import { useForm } from '@inertiajs/react';
import { BottomSheet } from '@/components/ui/bottom-sheet';
import { Button } from '@/components/ui/button';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Select, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';

/** Dialog tingkat permohonan: pembatalan (OPD pemilik/verifikator) dan pertanyaan/teguran pimpinan. */

export function CancelDialog({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <FormDialog onClose={onClose} title="Batalkan permohonan?" description="Semua tugas tim untuk permohonan ini berhenti. Tim Verifikasi akan diberi tahu."
            submitLabel="Batalkan permohonan" danger processing={form.processing} disabled={!form.data.reason.trim()}
            onSubmit={() => form.post(`/permohonan/${id}/batalkan`, { onSuccess: onClose })}>
            <Field label="Alasan pembatalan" required error={form.errors.reason}><Textarea value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
        </FormDialog>
    );
}

/** Tim Verifikasi menutup titik tunggu: OPD tidak membuka fase berikutnya. Hasil resmi sebelumnya tetap berlaku. */
export function CloseWaitDialog({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <FormDialog onClose={onClose} title="Tutup: tidak dilanjutkan" description="Permohonan berhenti di masa jeda. Hasil resmi bagian sebelumnya tetap berlaku dan OPD diberi tahu."
            submitLabel="Tutup permohonan" danger processing={form.processing} disabled={!form.data.reason.trim()}
            onSubmit={() => form.post(`/permohonan/${id}/tidak-dilanjutkan`, { onSuccess: onClose })}>
            <Field label="Alasan (dibaca OPD)" required error={form.errors.reason}><Textarea value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
        </FormDialog>
    );
}

const kinds = [
    { value: 'pertanyaan', label: 'Pertanyaan', tone: 'warning' as const },
    { value: 'teguran', label: 'Teguran', tone: 'danger' as const },
];

const quickTemplates: Record<string, string[]> = {
    pertanyaan: [
        'Mohon informasi perkembangan terbaru langkah ini dan kendala yang dihadapi.',
        'Kapan perkiraan langkah ini dapat diselesaikan?',
    ],
    teguran: [
        'Permohonan ini sudah melewati batas waktu. Mohon segera ditindaklanjuti hari ini.',
        'Mohon percepat penyelesaian atau sampaikan kendala secara tertulis.',
    ],
};

/** Lembar bawah di HP / dialog di desktop untuk pertanyaan atau teguran ke tim (docs/14 §1). */
export function InquiryDialog({ id, teams, onClose, defaultKind = 'pertanyaan', defaultTeamId }: {
    id: number;
    teams: { id: number; name: string }[];
    onClose: () => void;
    defaultKind?: 'pertanyaan' | 'teguran';
    defaultTeamId?: number | null;
}) {
    const initialTeam = (defaultTeamId && teams.some((t) => t.id === defaultTeamId)) ? defaultTeamId : (teams[0]?.id ?? '');
    const form = useForm({ kind: defaultKind, team_id: initialTeam, message: '' });
    const templates = quickTemplates[form.data.kind] ?? [];
    const submit = () => form.post(`/permohonan/${id}/pertanyaan`, { preserveScroll: true, onSuccess: onClose });

    return (
        <BottomSheet
            open
            onOpenChange={(o) => !o && onClose()}
            title="Kirim pertanyaan atau teguran"
            description="Tercatat di riwayat internal dan wajib dijawab tim yang dituju."
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>Batal</Button>
                    <Button onClick={submit} disabled={form.processing || !form.data.message.trim()}>
                        {form.data.kind === 'teguran' ? 'Kirim teguran' : 'Kirim pertanyaan'}
                    </Button>
                </>
            }
        >
            <div className="space-y-4">
                <ChoiceGroup layout="grid" label="Jenis" value={form.data.kind} onChange={(v) => form.setData('kind', v as 'pertanyaan' | 'teguran')} options={kinds} />
                <Field label="Untuk tim (otomatis pemegang langkah)">
                    <Select value={form.data.team_id} onChange={(e) => form.setData('team_id', Number(e.target.value))}>
                        {teams.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                    </Select>
                </Field>
                <div>
                    <p className="mb-1.5 text-xs font-medium text-muted">Kalimat siap pakai (ketuk untuk mengisi, bisa diubah):</p>
                    <div className="flex flex-wrap gap-1.5">
                        {templates.map((tpl) => (
                            <button
                                key={tpl}
                                type="button"
                                onClick={() => form.setData('message', tpl)}
                                className="rounded-lg border border-line bg-canvas px-2.5 py-1.5 text-left text-[11px] text-ink transition hover:border-brand-300"
                            >
                                {tpl}
                            </button>
                        ))}
                    </div>
                </div>
                <Field label="Pesan" required error={form.errors.message}>
                    <Textarea value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} rows={3} />
                </Field>
            </div>
        </BottomSheet>
    );
}
