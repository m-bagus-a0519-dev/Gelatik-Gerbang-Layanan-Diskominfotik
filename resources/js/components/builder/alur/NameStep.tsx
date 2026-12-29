import type { ReactNode } from 'react';
import { iconNames, Icon } from '@/components/icons';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Input, Textarea } from '@/components/ui/form';
import { cn } from '@/lib/utils';
import type { ServiceMeta } from './types';

/** Ikon navigasi aplikasi; tidak ditawarkan sebagai ikon layanan. */
const navIcons = ['home', 'inbox', 'user-cog', 'toggle-right', 'scroll-text', 'workflow', 'users', 'package', 'layout-grid', 'image', 'archive', 'key-round'];

/** Langkah 1: nama layanan, penjelasan untuk OPD, ikon, dan apakah layanannya darurat. */
export function NameStep({ meta, emergency, readOnly, onChange, onEmergency, channels, categories }: {
    meta: ServiceMeta; emergency: boolean; readOnly: boolean; onChange: (m: ServiceMeta) => void; onEmergency: (v: boolean) => void; channels: ReactNode;
    /** Kategori yang sudah dipakai layanan lain, sebagai saran. */
    categories: string[];
}) {
    return (
        <div className="max-w-xl space-y-4">
            <div>
                <h2 className="text-lg font-semibold text-slate-900">Layanan apa yang akan disusun?</h2>
                <p className="text-sm text-slate-500">Cukup nama dan penjelasan singkat. Semua bisa diubah lagi nanti.</p>
            </div>
            <fieldset disabled={readOnly} className="space-y-4 rounded-2xl bg-white p-5 ring-1 ring-slate-200">
                <Field label="Nama layanan" required><Input value={meta.name} placeholder="Mis. Fasilitas rapat daring" onChange={(e) => onChange({ ...meta, name: e.target.value })} /></Field>
                <Field label="Penjelasan untuk OPD"><Textarea rows={3} value={meta.description ?? ''} placeholder="Penjelasan singkat yang akan dibaca OPD di katalog layanan." onChange={(e) => onChange({ ...meta, description: e.target.value })} /></Field>
                <Field label="Kata kunci lain (opsional)" hint="Sebutan lain yang mungkin diketik OPD saat mencari. Tidak tampil di katalog."><Input value={meta.keywords ?? ''} maxLength={300} placeholder="Mis. zoom, vicon, rapat online" onChange={(e) => onChange({ ...meta, keywords: e.target.value })} /></Field>
                <Field label="Perkiraan lama pengerjaan (opsional)" hint="Tampil di katalog. Isian yang sama dengan di menu Layanan unggulan."><Input value={meta.estimate_label ?? ''} maxLength={60} placeholder="Mis. ± 2 hari kerja" onChange={(e) => onChange({ ...meta, estimate_label: e.target.value })} /></Field>
                <Field label="Kategori (opsional)" hint="Pilih kategori yang sudah ada agar layanan sejenis terkumpul, atau ketik yang baru."><Input list="kategori-layanan" value={meta.category ?? ''} placeholder="Mis. Infrastruktur, Aplikasi, Data" onChange={(e) => onChange({ ...meta, category: e.target.value })} /></Field>
                <datalist id="kategori-layanan">{categories.map((c) => <option key={c} value={c} />)}</datalist>
                <div>
                    <p className="mb-1.5 text-sm font-medium text-slate-700">Ikon</p>
                    <div className="flex flex-wrap gap-1.5">
                        {iconNames.filter((n) => !navIcons.includes(n)).map((n) => (
                            <button key={n} type="button" aria-label={n} aria-pressed={meta.icon === n} onClick={() => onChange({ ...meta, icon: n })}
                                className={cn('flex size-9 items-center justify-center rounded-lg ring-1 ring-inset', meta.icon === n ? 'bg-brand-900 text-gold-300 ring-brand-900' : 'bg-white text-slate-600 ring-slate-200')}>
                                <Icon name={n} className="size-4" />
                            </button>
                        ))}
                    </div>
                </div>
                <div>
                    <p className="mb-2 text-sm font-medium text-slate-700">Jenis layanan</p>
                    <ChoiceGroup layout="stack" label="Jenis layanan" value={emergency ? 'darurat' : 'biasa'} onChange={(v) => onEmergency(v === 'darurat')} options={[
                        { value: 'biasa', label: 'Biasa', description: 'Tim Verifikasi memeriksa berkas dulu, lalu tim bekerja.' },
                        { value: 'darurat', label: 'Darurat', description: 'Tim teknis langsung bekerja sambil Tim Verifikasi memeriksa berkas. Di alur, tarik garis dari OPD mengajukan ke keduanya. Surat boleh menyusul.' },
                    ]} />
                </div>
            </fieldset>
            <section className="rounded-2xl bg-white p-5 ring-1 ring-slate-200">
                <h3 className="mb-1 font-semibold text-slate-900">Jalur pengajuan dan batas waktu</h3>
                <p className="mb-4 text-sm text-slate-500">Akun OPD selalu bisa mengajukan. Atur jalur tambahan sesuai SOP layanan ini.</p>
                {channels}
            </section>
        </div>
    );
}
