import { router } from '@inertiajs/react';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Input } from '@/components/ui/form';
import { Switch } from '@/components/ui/switch';

export interface ChannelService { id: number; allow_letter: boolean; require_items: boolean; bot_mode: 'none' | 'intake' | 'full'; stall_days: number | null; stall_default: number; bot_keys: { name: string; level: number; reach: string }[] }

/** Jalur pengajuan dan batas tertahan layanan (docs/20 §1, docs/14 §8). Disimpan langsung dan berlaku untuk versi yang sedang terbit; draf alur tidak ikut tersentuh. */
export function ServiceChannels({ service }: { service: ChannelService }) {
    const save = (patch: Partial<Pick<ChannelService, 'allow_letter' | 'bot_mode' | 'require_items'>>) => router.put(`/penyusun/${service.id}/jalur`, patch, { preserveScroll: true, preserveState: true, only: ['service', 'flash'] });
    return (
        <div className="space-y-5">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="text-sm font-semibold text-slate-900">Lewat surat resmi</p>
                    <p className="mt-0.5 text-sm text-slate-500">Tim Verifikasi atau admin website menginput surat atas nama OPD, dan Tim Verifikasi boleh mengisi formulir OPD di layanan ini. Berlaku langsung.</p>
                </div>
                <Switch checked={service.allow_letter} onCheckedChange={(v) => save({ allow_letter: v })} label="Lewat surat resmi" />
            </div>
            <div>
                <p className="mb-2 text-sm font-semibold text-slate-900">Lewat bot atau aplikasi</p>
                <ChoiceGroup layout="stack" label="Lewat bot atau aplikasi" value={service.bot_mode} onChange={(v) => save({ bot_mode: v })} options={[
                    { value: 'none', label: 'Tidak lewat bot', description: 'Untuk layanan yang harus selalu memakai akun.' },
                    { value: 'intake', label: 'Terima berkas, lalu wajib akun', description: 'Untuk layanan dengan dokumen sensitif. Berkas masuk ke Titipan berkas.' },
                    { value: 'full', label: 'Bisa sampai selesai', description: 'Untuk layanan sederhana. Pemohon tidak perlu akun; hasilnya lewat tautan.' },
                ]} />
                {service.bot_mode !== 'none' && (
                    <div className="mt-3 rounded-xl bg-slate-50 px-4 py-3 text-sm">
                        <p className="font-semibold text-slate-800">Kunci yang bisa membaca layanan ini</p>
                        {service.bot_keys.length ? (
                            <ul className="mt-1.5 space-y-1 text-slate-600">{service.bot_keys.map((k) => <li key={k.name}><b className="font-medium text-slate-800">{k.name}</b>: {(service.bot_mode === 'intake' && k.level >= 4 ? 'Hanya kirimannya sendiri' : k.reach).toLowerCase()}</li>)}</ul>
                        ) : <p className="mt-1 text-slate-500">Belum ada. Superadmin membuatnya di Akses API.</p>}
                    </div>
                )}
            </div>
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="text-sm font-semibold text-slate-900">Wajib pilih kebutuhan</p>
                    <p className="mt-0.5 text-sm text-slate-500">Pemohon harus memilih minimal satu kebutuhan sebelum mengirim. Hanya berpengaruh bila formulir pengajuannya menawarkan kebutuhan.</p>
                </div>
                <Switch checked={service.require_items} onCheckedChange={(v) => save({ require_items: v })} label="Wajib pilih kebutuhan" />
            </div>
            <label className="flex flex-wrap items-center justify-between gap-3">
                <span>
                    <span className="block text-sm font-semibold text-slate-900">Batas tertahan</span>
                    <span className="mt-0.5 block text-sm text-slate-500">Lewat batas ini, langkah ditandai tertahan dan pengawas dikabari. Kosong = {service.stall_default} hari kerja.</span>
                </span>
                <span className="flex items-center gap-2 text-sm text-slate-600">
                    <Input type="number" min={1} max={90} className="w-20" defaultValue={service.stall_days ?? ''} placeholder={String(service.stall_default)}
                        onBlur={(e) => { const v = e.target.value ? Number(e.target.value) : null; if (v !== service.stall_days) router.put(`/penyusun/${service.id}/jalur`, { stall_days: v }, { preserveScroll: true, preserveState: true, only: ['service', 'flash', 'errors'] }); }} />
                    hari kerja
                </span>
            </label>
        </div>
    );
}
