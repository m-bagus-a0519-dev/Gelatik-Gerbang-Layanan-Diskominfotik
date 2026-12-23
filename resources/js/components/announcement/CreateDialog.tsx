import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { FormDialog } from '@/components/ui/form-dialog';
import { Checkbox, Field, Input, Select, Textarea } from '@/components/ui/form';

interface Opd { id: number; name: string; short: string | null }

/** Dialog membuat pemberitahuan: jenis, isi, jadwal, OPD tujuan, dan apakah OPD perlu menandai sudah diterima. */
export function CreateDialog({ kinds, opds, sender, senderTeams = [], onClose }: {
    kinds: { value: string; label: string }[]; opds: Opd[]; sender: string | null; senderTeams?: { id: number; name: string }[]; onClose: () => void;
}) {
    const form = useForm({
        kind: kinds[0]?.value ?? 'informasi', title: '', body: '', starts_on: '', ends_on: '',
        needs_ack: true, all_opds: false, opd_ids: [] as number[], team_id: senderTeams.find((t) => t.name === sender)?.id ?? senderTeams[0]?.id ?? null as number | null,
    });
    const [filter, setFilter] = useState('');
    const shown = useMemo(() => {
        const f = filter.trim().toLowerCase();
        return f ? opds.filter((o) => o.name.toLowerCase().includes(f) || (o.short ?? '').toLowerCase().includes(f)) : opds;
    }, [filter, opds]);
    const toggle = (id: number) =>
        form.setData('opd_ids', form.data.opd_ids.includes(id) ? form.data.opd_ids.filter((x) => x !== id) : [...form.data.opd_ids, id]);
    const count = form.data.all_opds ? opds.length : form.data.opd_ids.length;

    return (
        <FormDialog
            onClose={onClose}
            size="lg"
            title="Pemberitahuan baru ke OPD"
            description={`Dikirim atas nama ${senderTeams.length > 1 ? 'tim yang Anda pilih' : sender ?? senderTeams[0]?.name ?? 'instansi'}. OPD menerima notifikasi dan melihatnya di beranda.`}
            submitLabel={count ? `Kirim ke ${count} OPD` : 'Kirim'}
            processing={form.processing}
            disabled={!form.data.title.trim() || !form.data.body.trim() || count === 0}
            onSubmit={() => form.post('/pemberitahuan', { onSuccess: onClose })}
        >
            <div className="space-y-4">
                {senderTeams.length > 1 && (
                    <Field label="Atas nama" hint="Anda anggota atau koordinator beberapa tim; pilih tim pengirim." error={form.errors.team_id}>
                        <Select value={form.data.team_id ?? ''} onChange={(e) => form.setData('team_id', Number(e.target.value))}>
                            {senderTeams.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                        </Select>
                    </Field>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Jenis kegiatan" required error={form.errors.kind}>
                        <Select value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                            {kinds.map((k) => <option key={k.value} value={k.value}>{k.label}</option>)}
                        </Select>
                    </Field>
                    <Field label="Judul" required error={form.errors.title}>
                        <Input value={form.data.title} maxLength={200} placeholder="Mis. Pemindaian kerentanan situs OPD" onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                </div>
                <Field label="Isi pemberitahuan" required error={form.errors.body} hint="Tulis apa yang akan dilakukan, dampaknya bagi OPD, dan apa yang perlu OPD siapkan.">
                    <Textarea rows={5} maxLength={4000} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Mulai" error={form.errors.starts_on} hint="Kosongkan bila tidak terjadwal.">
                        <Input type="date" value={form.data.starts_on} onChange={(e) => form.setData('starts_on', e.target.value)} />
                    </Field>
                    <Field label="Selesai" error={form.errors.ends_on}>
                        <Input type="date" value={form.data.ends_on} min={form.data.starts_on || undefined} onChange={(e) => form.setData('ends_on', e.target.value)} />
                    </Field>
                </div>
                <Checkbox checked={form.data.needs_ack} onChange={(v) => form.setData('needs_ack', v)} label="Minta OPD menandai sudah diterima"
                    description="Anda bisa melihat OPD mana yang sudah dan belum menerima pemberitahuan." />

                <div className="rounded-xl ring-1 ring-slate-200">
                    <div className="flex flex-col gap-3 border-b border-slate-100 p-3 sm:flex-row sm:items-center">
                        <div className="flex-1"><Checkbox checked={form.data.all_opds} onChange={(v) => form.setData('all_opds', v)} label="Semua OPD" /></div>
                        {!form.data.all_opds && <Input className="sm:w-60" placeholder="Cari OPD" value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Cari OPD" />}
                    </div>
                    {!form.data.all_opds && (
                        <div className="max-h-56 space-y-2 overflow-y-auto p-3 scrollbar-thin">
                            {shown.map((o) => <Checkbox key={o.id} checked={form.data.opd_ids.includes(o.id)} onChange={() => toggle(o.id)} label={o.name} />)}
                            {!shown.length && <p className="text-sm text-slate-500">Tidak ada OPD yang cocok.</p>}
                        </div>
                    )}
                    {form.errors.opd_ids && <p className="px-3 pb-3 text-xs font-medium text-rose-600">{form.errors.opd_ids}</p>}
                </div>
            </div>
        </FormDialog>
    );
}
