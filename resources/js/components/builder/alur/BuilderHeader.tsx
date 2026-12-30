import { Link, router } from '@inertiajs/react';
import { Download, Ellipsis, PencilLine, Save, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { MenuButton } from '@/components/ui/menu-button';
import { cn, formatDate } from '@/lib/utils';

/**
 * Kepala penyusun alur: nama, status versi, pilihan versi, simpan draf. Ekspor, impor, dan hapus draf ada di menu "Lainnya"
 * supaya lebar tombol sama saat melihat dan mengedit, sehingga deretan langkah di bawahnya tidak bergeser (docs/28 A9).
 */
export function BuilderHeader({ serviceId, version, versions, name, dirty, readOnly, canDiscard, onSave }: {
    serviceId: number; version: { id: number; number: number; status: string }; versions: { id: number; number: number; status: string; published_at?: string | null }[];
    name: string; dirty: boolean; readOnly: boolean; canDiscard: boolean; onSave: () => void;
}) {
    const fileRef = useRef<HTMLInputElement>(null);
    const [discarding, setDiscarding] = useState(false);
    const base = `/penyusun/${serviceId}/versi/${version.id}`;
    return (
        <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div className="min-w-0">
                <Link href="/penyusun" className="text-sm font-medium text-slate-500 hover:text-brand-800">‹ Penyusun layanan</Link>
                <div className="mt-1 flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-bold tracking-tight text-slate-900">{name}</h1>
                    {readOnly ? <Badge tone={version.status === 'published' ? 'green' : 'slate'}>{version.status === 'published' ? 'Aktif' : `Lama (v${version.number})`}</Badge> : <Badge tone="amber">Draf</Badge>}
                    <span className={cn('text-xs font-medium text-amber-700', !dirty && 'invisible')}>Belum disimpan</span>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <select value={version.id} onChange={(e) => router.get(`/penyusun/${serviceId}/versi/${e.target.value}`)} className="h-9 rounded-lg bg-white px-2 text-sm ring-1 ring-slate-200" aria-label="Versi">
                    {versions.map((v) => <option key={v.id} value={v.id}>{v.status === 'draft' ? 'Draf' : v.status === 'published' ? `Aktif (sejak ${formatDate(v.published_at)})` : `Lama v${v.number}`}</option>)}
                </select>
                <Slot name="builder.toolbar" />
                <MenuButton size="md" label="Lainnya" icon={<Ellipsis />} items={[
                    { label: 'Ekspor', hint: 'Unduh susunan versi ini sebagai berkas.', icon: <Download />, onSelect: () => { window.location.href = `${base}/ekspor`; } },
                    ...(readOnly ? [] : [{ label: 'Impor', hint: 'Ganti isi draf dengan berkas hasil ekspor.', icon: <Upload />, onSelect: () => fileRef.current?.click() }]),
                    ...(!readOnly && canDiscard ? [{ label: 'Hapus draf', hint: 'Kembali ke versi yang terbit.', icon: <Trash2 />, danger: true, onSelect: () => setDiscarding(true) }] : []),
                ]} />
                {!readOnly && <input ref={fileRef} type="file" accept="application/json,.json" className="hidden" onChange={(e) => e.target.files?.[0] && router.post(`${base}/impor`, { file: e.target.files[0] }, { forceFormData: true })} />}
                {readOnly
                    ? <Button onClick={() => router.post(version.status === 'published' ? `/penyusun/${serviceId}/ubah` : `${base}/draf`)}><PencilLine /> {version.status === 'published' ? 'Edit' : 'Edit dari versi ini'}</Button>
                    : <Button variant="secondary" onClick={onSave} disabled={!dirty}><Save /> Simpan draf</Button>}
            </div>
            <Dialog open={discarding} onOpenChange={setDiscarding} title="Hapus draf ini?" description="Perubahan di draf hilang. Versi yang sedang terbit tidak berubah."
                footer={<><Button variant="ghost" onClick={() => setDiscarding(false)}>Batal</Button><Button variant="danger" onClick={() => router.delete(base)}>Hapus draf</Button></>}>
                <p className="text-sm text-slate-600">Anda bisa menekan Edit lagi kapan saja untuk mulai dari versi yang terbit.</p>
            </Dialog>
        </div>
    );
}
