import { Link, router } from '@inertiajs/react';
import { Download, Save, Upload } from 'lucide-react';
import { useRef } from 'react';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClass } from '@/components/ui/button';
import { cn, formatDate } from '@/lib/utils';

/** Kepala penyusun alur: nama, status versi, pilihan versi, ekspor, impor, simpan draf. */
export function BuilderHeader({ serviceId, version, versions, name, dirty, readOnly, onSave }: {
    serviceId: number; version: { id: number; number: number; status: string }; versions: { id: number; number: number; status: string; published_at?: string | null }[];
    name: string; dirty: boolean; readOnly: boolean; onSave: () => void;
}) {
    const fileRef = useRef<HTMLInputElement>(null);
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
                <a href={`${base}/ekspor`} className={buttonClass({ variant: 'secondary' })}><Download /> Ekspor</a>
                <Slot name="builder.toolbar" />
                {!readOnly && (
                    <>
                        <Button variant="secondary" onClick={() => fileRef.current?.click()}><Upload /> Impor</Button>
                        <input ref={fileRef} type="file" accept="application/json,.json" className="hidden" onChange={(e) => e.target.files?.[0] && router.post(`${base}/impor`, { file: e.target.files[0] }, { forceFormData: true })} />
                    </>
                )}
                {readOnly
                    ? <Button onClick={() => router.post(`${base}/draf`)}>Buat draf dari versi ini</Button>
                    : <Button variant="secondary" onClick={onSave} disabled={!dirty}><Save /> Simpan draf</Button>}
            </div>
        </div>
    );
}
