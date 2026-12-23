import { useForm } from '@inertiajs/react';
import { RotateCcw, Save } from 'lucide-react';
import { useEffect, useState, type CSSProperties } from 'react';
import { Logo } from '@/components/Brand';
import { Tapis } from '@/components/Tapis';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Input } from '@/components/ui/form';
import { PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';

interface Tema { utama: string; aksen: string; sudut: string }
interface Props { theme: Tema; presets: { nama: string; utama: string; aksen: string }[]; defaults: Tema }

/** Tema portal: pilihan siap pakai, warna sendiri, bentuk sudut, dan pratinjau yang dihitung server. */
export default function Theme({ theme, presets, defaults }: Props) {
    const form = useForm<Tema>(theme);
    const { data, setData } = form;
    const [preview, setPreview] = useState<{ variabel: Record<string, string>; peringatan: string[] }>({ variabel: {}, peringatan: [] });

    useEffect(() => {
        if (![data.utama, data.aksen].every((c) => /^#[0-9A-Fa-f]{6}$/.test(c))) return;
        const abort = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/admin/tema/pratinjau?${new URLSearchParams({ ...data })}`, { headers: { Accept: 'application/json' }, signal: abort.signal })
                .then((r) => (r.ok ? r.json() : null)).then((r) => r && setPreview(r)).catch(() => {});
        }, 200);
        return () => { clearTimeout(timer); abort.abort(); };
    }, [data.utama, data.aksen, data.sudut]);

    const color = (key: 'utama' | 'aksen', label: string, hint: string) => (
        <Field label={label} hint={hint} error={form.errors[key]}>
            <div className="flex gap-2">
                <input type="color" aria-label={`Pilih ${label.toLowerCase()}`} value={/^#[0-9A-Fa-f]{6}$/.test(data[key]) ? data[key] : '#000000'} onChange={(e) => setData(key, e.target.value.toUpperCase())} className="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-line bg-white p-1" />
                <Input value={data[key]} maxLength={7} onChange={(e) => setData(key, e.target.value)} />
            </div>
        </Field>
    );

    return (
        <AppLayout title="Tema" active="tema">
            <PageHeader title="Tema" description="Berlaku untuk semua pengguna setelah disimpan. Nama dan logo diatur di Identitas portal."
                actions={<><Button variant="secondary" onClick={() => setData(defaults)}><RotateCcw /> Bawaan</Button><Button disabled={form.processing || !form.isDirty} onClick={() => form.put('/admin/tema')}><Save /> Simpan</Button></>} />
            <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
                <Card>
                    <CardBody className="space-y-6 pt-5">
                        <div>
                            <p className="mb-2 text-sm font-medium text-slate-700">Pilihan siap pakai</p>
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                {presets.map((p) => (
                                    <button key={p.nama} type="button" onClick={() => setData((d) => ({ ...d, utama: p.utama, aksen: p.aksen }))}
                                        className={cn('flex min-h-11 items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm font-medium text-slate-800 ring-1', data.utama === p.utama && data.aksen === p.aksen ? 'bg-brand-50 ring-brand-500' : 'ring-slate-200 hover:ring-slate-300')}>
                                        <span className="flex shrink-0 overflow-hidden rounded-md"><span className="size-5" style={{ background: p.utama }} /><span className="size-5" style={{ background: p.aksen }} /></span>{p.nama}
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {color('utama', 'Warna utama', 'Bilah atas, menu, dan tombol. Pilih yang gelap.')}
                            {color('aksen', 'Warna aksen', 'Tombol masuk dan penanda.')}
                        </div>
                        <div>
                            <p className="mb-2 text-sm font-medium text-slate-700">Bentuk sudut</p>
                            <ChoiceGroup label="Bentuk sudut" value={data.sudut} onChange={(v) => setData('sudut', v)} options={[{ value: 'tegas', label: 'Tegas' }, { value: 'standar', label: 'Standar' }, { value: 'membulat', label: 'Membulat' }]} />
                        </div>
                        {preview.peringatan.map((w) => <p key={w} className="rounded-xl bg-[#FCF1DC] px-4 py-3 text-sm text-[#7A4A06]">{w}</p>)}
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Pratinjau" description="Belum tersimpan." />
                    <CardBody>
                        <div style={{ ...baseVars, ...preview.variabel } as CSSProperties} className="overflow-hidden rounded-2xl border border-line bg-canvas">
                            <div className="relative overflow-hidden bg-brand-900 px-4 py-3">
                                <Tapis className="absolute inset-0 text-gold-400" opacity={0.13} />
                                <div className="relative flex items-center justify-between gap-3"><Logo light /><span className="rounded-xl bg-gold-400 px-3 py-1.5 text-xs font-bold text-brand-950">Masuk</span></div>
                            </div>
                            <div className="space-y-3 p-4">
                                <div className="rounded-2xl border border-line bg-white p-4">
                                    <p className="text-sm font-semibold text-ink">Permohonan subdomain</p>
                                    <span className="mt-2 inline-block rounded-md bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">Sedang dikerjakan</span>
                                    <p className="mt-2 text-sm font-medium text-brand-700">Lihat permohonan</p>
                                </div>
                                <span className="inline-flex h-9 items-center rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white">Kirim permohonan</span>
                            </div>
                        </div>
                    </CardBody>
                </Card>
            </div>
        </AppLayout>
    );
}

/** Nilai bawaan dari app.css, supaya pratinjau tidak mengikuti tema yang sedang tersimpan. */
const baseVars: Record<string, string> = {
    '--color-brand-50': '#e7eefb', '--color-brand-100': '#d3e0f7', '--color-brand-500': '#2c55b0', '--color-brand-700': '#1b346f', '--color-brand-900': '#13213f', '--color-brand-950': '#0c162b',
    '--color-gold-300': '#f6c76b', '--color-gold-400': '#f2b33d', '--radius-md': '0.375rem', '--radius-lg': '0.5rem', '--radius-xl': '0.75rem', '--radius-2xl': '1rem',
};
