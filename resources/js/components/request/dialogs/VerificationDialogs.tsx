import { useForm } from '@inertiajs/react';
import { ComponentValue } from '@/components/CardFields';
import { Checkbox, Field, Textarea } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import type { ActionOf, StageData } from '../types';

/** Dialog Tim Verifikasi: berkas lengkap (dengan klasifikasi tahap opsional) dan dialog catatan wajib (kembalikan/tolak). */

export function VerifyDialog({ stage, action, onClose }: { stage: StageData; action: ActionOf<'verify'>; onClose: () => void }) {
    // Tahap opsional yang mengikuti isian OPD sudah tercentang sesuai jawabannya; verifikator tetap bisa mengubah.
    const form = useForm({ selected: action.optional.filter((o) => o.suggested === true).map((o) => o.key), note: '' });
    const toggle = (key: string, on: boolean) => form.setData('selected', on ? [...form.data.selected, key] : form.data.selected.filter((k) => k !== key));
    return (
        <FormDialog onClose={onClose} title="Berkas lengkap, teruskan ke tim" description="Catatan Anda ikut ke instruksi tim. OPD hanya melihat bahwa berkas lengkap."
            submitLabel="Teruskan ke tim" processing={form.processing} onSubmit={() => form.post(`/tahap/${stage.id}/verify`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-5">
                {(action.checks ?? []).length > 0 && (
                    <div>
                        <p className="mb-2 text-sm font-semibold text-slate-800">Yang perlu diperiksa</p>
                        <dl className="space-y-3 rounded-xl bg-amber-50/50 p-4 ring-1 ring-amber-200">
                            {action.checks!.map((c) => <ComponentValue key={`${c.card}-${c.key}`} c={c} />)}
                        </dl>
                    </div>
                )}
                {action.optional.length > 0 && (
                    <div>
                        <p className="mb-2 text-sm font-semibold text-slate-800">Klasifikasi: langkah opsional yang dijalankan</p>
                        <div className="space-y-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                            {action.optional.map((o) => (
                                <Checkbox key={o.key} label={o.name}
                                    description={[o.hint, o.suggested === true ? 'Disarankan: OPD menjawab "ya".' : o.suggested === false ? 'OPD menjawab "tidak".' : null].filter(Boolean).join(' ') || undefined}
                                    checked={form.data.selected.includes(o.key)} onChange={(v) => toggle(o.key, v)} />
                            ))}
                        </div>
                    </div>
                )}
                <Field label="Catatan untuk tim (internal)" error={form.errors.note}>
                    <Textarea value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Contoh: aplikasi mengolah data pribadi, mohon perhatian khusus." />
                </Field>
            </div>
        </FormDialog>
    );
}

export function NoteDialog({ stage, action, title, description, label, submit, danger, askIdentity, askFile, fields = [], onClose }: {
    stage: StageData; action: string; title: string; description: string; label: string; submit: string; danger?: boolean; askIdentity?: boolean; askFile?: boolean; fields?: ActionOf<'return_to_opd'>['fields']; onClose: () => void;
}) {
    const form = useForm<{ note: string; invalid_identity: boolean; require_file: boolean; fields: string[] }>({ note: '', invalid_identity: false, require_file: false, fields: [] });
    const pick = (ref: string, on: boolean) => form.setData('fields', on ? [...form.data.fields, ref] : form.data.fields.filter((x) => x !== ref));
    const cards = [...new Set(fields.map((f) => f.card))];
    return (
        <FormDialog onClose={onClose} title={title} description={description} submitLabel={submit} danger={danger} processing={form.processing}
            disabled={!form.data.note.trim()} onSubmit={() => form.post(`/tahap/${stage.id}/${action}`, { preserveScroll: true, onSuccess: onClose })}>
            <Field label={label} required error={form.errors.note}><Textarea rows={4} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
            {fields.length > 0 && (
                <fieldset className="mt-4">
                    <legend className="text-sm font-semibold text-slate-800">Jawaban mana yang harus diganti OPD?</legend>
                    <p className="mt-0.5 mb-2 text-xs text-slate-500">Jawaban baru menggantikan yang lama untuk semua tim. Yang lama tersimpan di formulir perbaikan.</p>
                    <div className="max-h-64 space-y-3 overflow-y-auto rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                        {cards.map((card) => (
                            <div key={card} className="space-y-2">
                                {cards.length > 1 && <p className="text-xs font-semibold text-slate-500">{card}</p>}
                                {fields.filter((f) => f.card === card).map((f) => (
                                    <Checkbox key={f.ref} label={f.label} checked={form.data.fields.includes(f.ref)} onChange={(v) => pick(f.ref, v)} />
                                ))}
                            </div>
                        ))}
                    </div>
                    {form.errors.fields && <p className="mt-1 text-xs font-medium text-rose-600">{form.errors.fields}</p>}
                </fieldset>
            )}
            {askFile && !form.data.fields.length && (
                <div className="mt-4">
                    <Checkbox checked={form.data.require_file} onChange={(v) => form.setData('require_file', v)} label="Wajib unggah berkas baru"
                        description={fields.length > 0 ? 'Untuk berkas tambahan yang tidak ditanyakan di formulir. Berkasnya terbaca semua tim.' : 'Centang bila yang salah adalah berkasnya. OPD tidak bisa menjawab dengan catatan saja.'} />
                </div>
            )}
            {askIdentity && (
                <div className="mt-4">
                    <Checkbox checked={form.data.invalid_identity} onChange={(v) => form.setData('invalid_identity', v)} label="Identitas pemohon tidak sah"
                        description="Admin website dikabari untuk memeriksa akunnya. Akun tidak langsung dinonaktifkan." />
                </div>
            )}
        </FormDialog>
    );
}
