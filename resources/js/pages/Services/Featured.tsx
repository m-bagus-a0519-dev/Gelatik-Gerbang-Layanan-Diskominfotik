import { useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, GripVertical, Save, Zap } from 'lucide-react';
import { useState } from 'react';
import { HeroTextCard } from '@/components/featured/HeroTextCard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Checkbox, Input } from '@/components/ui/form';
import { PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';
import type { Hero, SharedProps } from '@/types';

/**
 * Pengaturan Layanan unggulan (admin website & superadmin, docs/16 §3a):
 * admin memilih apakah layanan unggulan ditampilkan di desktop dan/atau HP (opsional),
 * mengatur urutan dengan seret/panah, perkiraan lama, tanda cepat (⚡), dan melihat jumlah diajukan 90 hari.
 */

interface Row {
    id: number;
    code: string;
    name: string;
    category?: string | null;
    icon: string;
    estimate_label: string;
    featured: boolean;
    featured_order: number;
    is_fast: boolean;
    requests_90d: number;
}

interface Settings {
    show_desktop: boolean;
    show_mobile: boolean;
    fallback: 'popular' | 'category';
}

const fallbackOptions = [
    { value: 'popular', label: 'Otomatis 6 terpopuler (90 hari)', description: 'Dipakai bila belum ada layanan unggulan yang dicentang.' },
    { value: 'category', label: 'Tampilkan semua per kategori', description: 'Tidak menampilkan blok unggulan bila belum ada yang dipilih.' },
];

export default function FeaturedServicesPage({ services, settings, heroDefaults }: { services: Row[]; settings: Settings; heroDefaults: Hero }) {
    const { hero } = usePage<SharedProps>().props;
    const form = useForm({
        hero,
        show_desktop: settings.show_desktop,
        show_mobile: settings.show_mobile,
        fallback: settings.fallback,
        services: services.map((s, idx) => ({ ...s, featured_order: idx + 1 })),
    });
    const [dragIdx, setDragIdx] = useState<number | null>(null);

    const rows = form.data.services;
    const setRows = (next: Row[]) => form.setData('services', next.map((r, i) => ({ ...r, featured_order: i + 1 })));
    const updateRow = (i: number, patch: Partial<Row>) => setRows(rows.map((r, idx) => (idx === i ? { ...r, ...patch } : r)));

    const move = (from: number, to: number) => {
        if (to < 0 || to >= rows.length || from === to) return;
        const copy = [...rows];
        const [item] = copy.splice(from, 1);
        copy.splice(to, 0, item);
        setRows(copy);
    };

    const pickedCount = rows.filter((r) => r.featured).length;

    return (
        <AppLayout title="Layanan unggulan" active="unggulan">
            <PageHeader
                title="Layanan unggulan"
                description="Atur tulisan halaman depan dan layanan yang disorot di halaman depan publik dan beranda OPD. Tampilan layanan unggulan bersifat opsional dan dapat dinyalakan atau dimatikan terpisah untuk desktop dan HP."
                actions={
                    <Button onClick={() => form.put('/penyusun/unggulan', { preserveScroll: true })} disabled={form.processing}>
                        <Save /> Simpan pengaturan
                    </Button>
                }
            />

            <HeroTextCard value={form.data.hero} defaults={heroDefaults} errors={form.errors} onChange={(v) => form.setData('hero', v)} />

            <div className="mb-6 grid gap-6 lg:grid-cols-2">
                <Card className="rounded-2xl border border-line shadow-none ring-0">
                    <CardHeader title="Tampilkan layanan unggulan (opsional)" description="Matikan bila ingin halaman depan dan beranda OPD langsung menampilkan daftar per kategori." />
                    <div className="space-y-3 px-5 pb-5">
                        <Checkbox
                            checked={form.data.show_desktop}
                            onChange={(v) => form.setData('show_desktop', v)}
                            label="Tampilkan bagian Layanan unggulan di desktop"
                        />
                        <Checkbox
                            checked={form.data.show_mobile}
                            onChange={(v) => form.setData('show_mobile', v)}
                            label="Tampilkan ubin Layanan unggulan (maks. 6) di web mobile / HP"
                        />
                    </div>
                </Card>

                <Card className="rounded-2xl border border-line shadow-none ring-0">
                    <CardHeader title="Bila tidak ada layanan yang dipilih" description="Perilaku cadangan ketika belum ada satu pun layanan yang dicentang sebagai unggulan." />
                    <div className="px-5 pb-5">
                        <ChoiceGroup
                            layout="grid"
                            value={form.data.fallback}
                            onChange={(v) => form.setData('fallback', v as Settings['fallback'])}
                            options={fallbackOptions}
                        />
                    </div>
                </Card>
            </div>

            <Card className="overflow-hidden rounded-2xl border border-line shadow-none ring-0">
                <CardHeader
                    title="Urutan & atribut layanan aktif"
                    description={`Seret baris atau gunakan tombol panah untuk mengatur urutan. ${pickedCount} layanan ditandai unggulan (maksimal 6 tampil di HP).`}
                />
                <div className="overflow-x-auto border-t border-slate-100">
                    <table className="w-full min-w-[740px] text-left text-sm">
                        <thead className="bg-canvas text-xs font-semibold text-muted">
                            <tr>
                                <th className="w-20 px-4 py-3">Urutan</th>
                                <th className="px-4 py-3">Layanan</th>
                                <th className="w-28 px-4 py-3 text-center">Unggulan</th>
                                <th className="w-48 px-4 py-3">Perkiraan lama</th>
                                <th className="w-32 px-4 py-3 text-center">Cepat (⚡)</th>
                                <th className="w-36 px-4 py-3 text-right">Diajukan 90 hari</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {rows.map((r, i) => (
                                <tr
                                    key={r.id}
                                    draggable
                                    onDragStart={() => setDragIdx(i)}
                                    onDragOver={(e) => e.preventDefault()}
                                    onDrop={() => {
                                        if (dragIdx !== null) move(dragIdx, i);
                                        setDragIdx(null);
                                    }}
                                    className={cn('transition-colors hover:bg-slate-50', r.featured && 'bg-gold-50/40')}
                                >
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-1">
                                            <GripVertical className="size-4 cursor-grab text-slate-400" />
                                            <button type="button" onClick={() => move(i, i - 1)} disabled={i === 0} aria-label="Naikkan urutan" className="rounded p-1 text-slate-500 hover:bg-slate-200/70 disabled:opacity-30">
                                                <ArrowUp className="size-3.5" />
                                            </button>
                                            <button type="button" onClick={() => move(i, i + 1)} disabled={i === rows.length - 1} aria-label="Turunkan urutan" className="rounded p-1 text-slate-500 hover:bg-slate-200/70 disabled:opacity-30">
                                                <ArrowDown className="size-3.5" />
                                            </button>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <p className="font-semibold text-ink">{r.name}</p>
                                        <p className="text-xs text-muted">{r.code}{r.category ? ` · ${r.category}` : ''}</p>
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <div className="inline-flex justify-center">
                                            <Checkbox checked={r.featured} onChange={(v) => updateRow(i, { featured: v })} label="" />
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <Input
                                            value={r.estimate_label}
                                            onChange={(e) => updateRow(i, { estimate_label: e.target.value })}
                                            placeholder="Mis. ± 2 hari kerja"
                                            className="h-9 text-xs"
                                        />
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <button
                                            type="button"
                                            onClick={() => updateRow(i, { is_fast: !r.is_fast })}
                                            className={cn(
                                                'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold transition',
                                                r.is_fast ? 'bg-gold-100 text-[#7A4A06] ring-1 ring-gold-300' : 'bg-slate-100 text-slate-500 hover:bg-slate-200',
                                            )}
                                        >
                                            <Zap className="size-3.5" /> {r.is_fast ? 'Cepat' : 'Biasa'}
                                        </button>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Badge tone={r.requests_90d > 0 ? 'brand' : 'slate'}>{r.requests_90d} kali</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
        </AppLayout>
    );
}
