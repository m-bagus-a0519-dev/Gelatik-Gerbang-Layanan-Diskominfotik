import { router, useForm } from '@inertiajs/react';
import { OutputFields } from './OutputFields';
import { Eye, Lock, Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/utils';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Checkbox, Field, Select, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ActionOf, StageData } from '../types';

/** Dialog tim layanan: tandai selesai (dengan kartu informasi), munculkan kartu, dan pesan teknis ke OPD. */

const infoOptions = [
    { value: 'berhasil', label: 'Berhasil', tone: 'success' as const },
    { value: 'perubahan', label: 'Ada perubahan', tone: 'warning' as const },
    { value: 'masalah', label: 'Ada masalah', tone: 'danger' as const },
];

export function CompleteDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'complete'>; onClose: () => void }) {
    const d = stage.work?.draft;
    const form = useForm({ note: d?.note ?? '', info_status: d?.info_status ?? 'berhasil', info_message: d?.info_message ?? '', outputs: {} as Record<string, File>, output_links: { ...(d?.links ?? {}) } as Record<string, string> });
    const saveDraft = () => router.post(`/tahap/${stage.id}/draf`, { note: form.data.note, info_status: form.data.info_status, info_message: form.data.info_message, links: form.data.output_links }, { preserveScroll: true });
    const designated = stage.work?.designated ?? [];
    const outputs = action.outputs ?? [];
    const missing = outputs.some((o) => o.required && !form.data.outputs[o.key] && !form.data.output_links[o.key]);
    return (
        <FormDialog onClose={onClose} title={`Selesaikan "${stage.name}"`} description="Langkah berikutnya akan berjalan bila syaratnya terpenuhi."
            submitLabel="Tandai selesai" disabled={action.blocked || missing} processing={form.processing}
            extra={<Button variant="secondary" onClick={saveDraft} disabled={form.processing || action.blocked}><Save /> Simpan draf</Button>}
            onSubmit={() => form.post(`/tahap/${stage.id}/complete`, { forceFormData: true, preserveScroll: true, onSuccess: onClose })}>
            {action.blocked ? (
                <p className="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">Masih ada formulir yang belum direspons OPD. Tunggu respons, atau buka "Semua formulir dengan OPD" lalu pilih "Tutup formulir tanpa jawaban".</p>
            ) : (
                <div className="space-y-4">
                    {designated.length > 0 && !stage.work?.i_am_designated && <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Tugas ini ditunjuk kepada {designated.map((p) => p.name).join(', ')}. Anda tetap boleh menyelesaikannya; riwayat mencatat penunjukannya.</p>}
                    {d?.saved_at && <p className="text-xs text-slate-500">Draf terakhir disimpan {formatDateTime(d.saved_at)}{d.saved_by ? ` oleh ${d.saved_by}` : ''}. Berkas perlu diunggah ulang.</p>}
                    {/* U-4: bagian yang dibaca OPD dan catatan internal dibedakan tegas (warna, ikon, judul). */}
                    {action.info_card && (
                        <section className="space-y-3 rounded-xl bg-sky-50/70 p-4 ring-1 ring-sky-200">
                            <p className="flex items-center gap-1.5 text-xs font-semibold text-sky-800"><Eye className="size-3.5" /> Dibaca OPD</p>
                            <div>
                                <p className="mb-2 text-sm font-medium text-slate-700">Status informasi ke OPD</p>
                                <ChoiceGroup layout="grid" label="Status informasi" value={form.data.info_status} onChange={(v) => form.setData('info_status', v)} options={infoOptions} />
                            </div>
                            <Field label="Pesan untuk OPD"><Textarea value={form.data.info_message} onChange={(e) => form.setData('info_message', e.target.value)} placeholder="Ringkasan hasil yang bisa dibaca OPD." /></Field>
                        </section>
                    )}
                    {outputs.length > 0 && (
                        <OutputFields outputs={outputs} files={form.data.outputs} links={form.data.output_links} errors={form.errors as Record<string, string>}
                            onFile={(k, f) => form.setData('outputs', f ? { ...form.data.outputs, [k]: f } : Object.fromEntries(Object.entries(form.data.outputs).filter(([x]) => x !== k)))}
                            onLink={(k, v) => form.setData('output_links', { ...form.data.output_links, [k]: v })} />
                    )}
                    <section className="space-y-2 rounded-xl bg-slate-100/80 p-4 ring-1 ring-slate-300">
                        <p className="flex items-center gap-1.5 text-xs font-semibold text-slate-700"><Lock className="size-3.5" /> Hanya untuk tim, tidak terlihat OPD</p>
                        <Field label="Catatan serah terima untuk tim berikutnya"><Textarea className="bg-white" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                    </section>
                </div>
            )}
        </FormDialog>
    );
}

export function ShowCardDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'show_card'>; onClose: () => void }) {
    const form = useForm({ card_id: action.cards[0]?.id ?? 0, message: '' });
    return (
        <FormDialog onClose={onClose} title="Minta data atau formulir ke OPD" description="Kartu disusun admin tim di paket layanan. Pesan teknis opsional ditampilkan di atas kartu."
            submitLabel="Munculkan" processing={form.processing} disabled={!form.data.card_id}
            onSubmit={() => form.post(`/tahap/${stage.id}/show-card`, { preserveScroll: true, onSuccess: onClose })}>
            {action.cards.length === 0 ? <p className="text-sm text-slate-500">Tugas tim ini belum punya formulir tambahan.</p> : (
                <div className="space-y-4">
                    <Field label="Formulir">
                        <Select value={form.data.card_id} onChange={(e) => form.setData('card_id', Number(e.target.value))}>
                            {action.cards.map((c) => <option key={c.id} value={c.id}>{c.title} ({c.kind === 'info' ? 'informasi' : 'permintaan'})</option>)}
                        </Select>
                    </Field>
                    <Field label="Pesan teknis untuk OPD"><Textarea value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} /></Field>
                </div>
            )}
        </FormDialog>
    );
}

export function MessageDialog({ stage, onClose }: { stage: StageData; onClose: () => void }) {
    const form = useForm({ message: '', needs_reply: true });
    return (
        <FormDialog onClose={onClose} title="Pesan teknis ke OPD" description="Untuk hal teknis yang tidak tertampung di formulir. Tim Verifikasi bisa melihat pesan ini."
            submitLabel="Kirim pesan" processing={form.processing} disabled={!form.data.message.trim()}
            onSubmit={() => form.post(`/tahap/${stage.id}/message`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Pesan" required><Textarea rows={4} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} /></Field>
                <Checkbox checked={form.data.needs_reply} onChange={(v) => form.setData('needs_reply', v)} label="Minta balasan dari OPD" description="Tahap menunggu OPD sampai balasan masuk." />
            </div>
        </FormDialog>
    );
}

/** Alihkan penanggung jawab tahap ke anggota lain unit yang sama. */
export function ReassignDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'reassign'>; onClose: () => void }) {
    const others = action.members.filter((m) => m.id !== action.current);
    const form = useForm({ user_id: others[0]?.id ?? 0 });
    return (
        <FormDialog onClose={onClose} title="Alihkan penanggung jawab" description={`Pilih anggota ${stage.team.name} yang melanjutkan "${stage.name}". Ia menerima notifikasi.`}
            submitLabel="Alihkan" processing={form.processing} disabled={!form.data.user_id}
            onSubmit={() => form.post(`/tahap/${stage.id}/reassign`, { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Anggota" error={(form.errors as Record<string, string>).user_id}>
                <Select value={form.data.user_id} onChange={(e) => form.setData('user_id', Number(e.target.value))}>
                    {others.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </Select>
            </Field>
        </FormDialog>
    );
}
