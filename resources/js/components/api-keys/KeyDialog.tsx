import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, Save } from 'lucide-react';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { CheckGroup } from '@/components/ui/check-group';
import { Field, Input, Select } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { AppFields } from './AppFields';
import type { ApiKeyRow, KeyOptions } from './types';

/** Buat atau atur satu kunci. Kunci API Layanan: tingkat, layanan, webhook. Kunci agen: akun yang diwakili. Kunci aplikasi: paket fitur. */
export function KeyDialog({ row, options, onClose }: { row: ApiKeyRow | null; options: KeyOptions; onClose: () => void }) {
    const form = useForm({
        module: row?.module ?? 'layanan', name: row?.name ?? '', owner: row?.owner ?? '', expires_at: row?.expires_at ?? '', rate_per_minute: row?.rate_per_minute ?? 60,
        level: row?.level ?? 1, service_ids: row?.service_ids ?? null as number[] | null, webhook_url: row?.webhook_url ?? '',
        user_id: row?.user_id ? String(row.user_id) : '', content_key_id: row?.content_key_id ? String(row.content_key_id) : '',
        packages: row?.packages ?? ['penuh'], min_version: row?.min_version ?? '',
    });
    const { data, setData } = form;
    const errs = form.errors as Record<string, string>;
    const agent = data.module === 'agen';
    const app = data.module === 'aplikasi';
    const submit = () => {
        const opt = { preserveScroll: true, onSuccess: onClose };
        return row ? form.put(`/admin/akses-api/${row.id}`, opt) : form.post('/admin/akses-api', opt);
    };
    const names = Object.fromEntries(options.services.map((s) => [s.name, s.id]));
    return (
        <FormDialog onClose={onClose} size="lg" title={row ? `Atur ${row.name}` : 'Buat kunci'} submitLabel={row ? 'Simpan' : 'Buat kunci'} icon={<Save />} processing={form.processing} onSubmit={submit}>
            <div className="space-y-5">
                {!row && (
                    <ChoiceGroup layout="stack" label="Jenis kunci" value={data.module} onChange={(v) => setData('module', v)} options={[
                        { value: 'layanan', label: 'API Layanan', description: 'Untuk bot, LLM, dan otomasi. Isi data sesuai tingkat izin.' },
                        { value: 'aplikasi', label: 'API Aplikasi', description: 'Untuk aplikasi HP atau aplikasi lain. Penggunanya login dengan akun portal dan haknya sama dengan di web.' },
                        { value: 'agen', label: 'Akses Agen', description: 'Untuk AI yang menavigasi portal lewat MCP. Hanya membaca kondisi permohonan, tanpa isinya.' },
                    ]} />
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Nama kunci" required error={errs.name}><Input value={data.name} placeholder={agent ? 'Mis. Agen Pak Hendra' : app ? 'Mis. Aplikasi Android' : 'Mis. Bot WhatsApp'} onChange={(e) => setData('name', e.target.value)} /></Field>
                    <Field label="Penanggung jawab" error={errs.owner}><Input value={data.owner ?? ''} onChange={(e) => setData('owner', e.target.value)} /></Field>
                </div>

                {app ? <AppFields packages={options.packages} value={data.packages} version={data.min_version} errors={errs} onPackages={(v) => setData('packages', v)} onVersion={(v) => setData('min_version', v)} /> : agent ? (
                    <>
                        <Field label="Akun yang diwakili" required error={errs.user_id} hint="Agen hanya melihat permohonan yang boleh dilihat akun ini, dan berhenti bila akunnya dinonaktifkan.">
                            <Select value={data.user_id} onChange={(e) => setData('user_id', e.target.value)}>
                                <option value="">Pilih akun</option>
                                {options.accounts.map((a) => <option key={a.id} value={a.id}>{a.name}{a.unit ? ` · ${a.unit}` : ''}</option>)}
                            </Select>
                        </Field>
                        <Field label="Izin membaca isi (opsional)" error={errs.content_key_id} hint="Pasangkan kunci API Layanan tingkat 5 atau 6 bila agen perlu merangkum isi permohonan.">
                            <Select value={data.content_key_id} onChange={(e) => setData('content_key_id', e.target.value)}>
                                <option value="">Tidak dipasangkan</option>
                                {options.contentKeys.map((k) => <option key={k.id} value={k.id}>{k.name} · tingkat {k.level}</option>)}
                            </Select>
                        </Field>
                    </>
                ) : (
                    <>
                        <div>
                            <p className="mb-1 text-sm font-medium text-slate-700">Tingkat izin</p>
                            <p className="mb-2 text-xs text-slate-500">Tiap tingkat mencakup semua tingkat sebelumnya.</p>
                            <ChoiceGroup layout="stack" label="Tingkat izin" value={data.level} onChange={(v) => setData('level', v)}
                                options={options.levels.map((l) => ({ value: l.level, label: `${l.level}. ${l.label}`, description: l.description }))} />
                            {data.level >= 4 && (
                                <p className="mt-2 flex gap-2 rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                    <span>Mencakup <b className="font-semibold">semua permohonan</b> di layanan yang bisa sampai selesai lewat bot, termasuk yang diajukan lewat akun.
                                        {data.level >= 5 && ' Bila dipakai AI dari luar, isi permohonan keluar dari server dinas; pastikan dulu dengan pihak yang mengurus data pribadi.'}</span>
                                </p>
                            )}
                        </div>
                        <div>
                            <p className="mb-2 text-sm font-medium text-slate-700">Layanan</p>
                            <ChoiceGroup label="Layanan" value={data.service_ids === null} onChange={(all) => setData('service_ids', all ? null : [])}
                                options={[{ value: true, label: 'Semua yang dibuka untuk bot' }, { value: false, label: 'Pilih layanan' }]} />
                            {data.service_ids !== null && (
                                <div className="mt-3">
                                    {options.services.length ? (
                                        <CheckGroup label="Layanan yang dibuka" value={options.services.filter((s) => data.service_ids!.includes(s.id)).map((s) => s.name)} options={options.services.map((s) => s.name)}
                                            onChange={(v) => setData('service_ids', (v as string[]).map((n) => names[n]))} />
                                    ) : <p className="text-sm text-slate-500">Belum ada layanan yang membuka jalur bot. Admin website mengaturnya di Penyusun layanan.</p>}
                                </div>
                            )}
                        </div>
                        <Field label="Alamat webhook (opsional)" error={errs.webhook_url} hint="Portal mengirim kabar ke alamat ini saat data diminta, berkas perlu diperbaiki, atau hasil dikirim.">
                            <Input value={data.webhook_url ?? ''} placeholder="https://bot.contoh.go.id/kabar" onChange={(e) => setData('webhook_url', e.target.value)} />
                        </Field>
                        {row?.webhook_url && (
                            <div className="-mt-2 flex flex-wrap gap-4 text-sm font-semibold text-brand-700">
                                <button type="button" className="py-1 hover:underline" onClick={() => router.post(`/admin/akses-api/${row.id}/uji-webhook`, {}, { preserveScroll: true, preserveState: true })}>Kirim kabar uji</button>
                                <button type="button" className="py-1 hover:underline" onClick={() => router.post(`/admin/akses-api/${row.id}/rahasia-webhook`, {}, { preserveScroll: true, onSuccess: onClose })}>Ganti rahasia webhook</button>
                            </div>
                        )}
                    </>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Berlaku sampai (opsional)" error={errs.expires_at}><Input type="date" value={data.expires_at ?? ''} onChange={(e) => setData('expires_at', e.target.value)} /></Field>
                    <Field label={app ? 'Batas panggilan per menit, tiap perangkat' : 'Batas panggilan per menit'} error={errs.rate_per_minute}><Input type="number" min={1} max={600} value={data.rate_per_minute} onChange={(e) => setData('rate_per_minute', Number(e.target.value))} /></Field>
                </div>
            </div>
        </FormDialog>
    );
}
