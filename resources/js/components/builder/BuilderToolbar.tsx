import { Link, router } from '@inertiajs/react';
import { Columns3, Download, GitBranch, LayoutList, PlayCircle, Rocket, Save, Upload, Workflow } from 'lucide-react';
import { useRef } from 'react';
import { Slot } from '@/components/Slot';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn, formatDate } from '@/lib/utils';

/**
 * Kepala penyusun: judul dan status versi, pilihan tampilan (alur / kartu layanan; kolom / diagram), versi,
 * uji jalan, ekspor, panduan AI, impor, simpan, terbitkan. Label "Belum disimpan" selalu memakan tempat (U-7).
 */
export function BuilderToolbar({ service, version, versions, name, dirty, readOnly, issueCount, view, onView, mode, onMode, diagramOn, onTestRun, onSave, onPublish }: {
    service: { id: number }; version: { id: number; number: number; status: string }; versions: { id: number; number: number; status: string; published_at?: string | null }[];
    name: string; dirty: boolean; readOnly: boolean; issueCount: number;
    view: 'alur' | 'kartu'; onView: (v: 'alur' | 'kartu') => void; mode: 'kolom' | 'diagram'; onMode: (m: 'kolom' | 'diagram') => void; diagramOn: boolean;
    onTestRun: () => void; onSave: () => void; onPublish: () => void;
}) {
    const fileRef = useRef<HTMLInputElement>(null);
    const base = `/penyusun/${service.id}/versi/${version.id}`;
    const seg = (on: boolean) => cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium', on ? 'bg-white text-slate-900 shadow-soft' : 'text-slate-500');
    const linkBtn = 'inline-flex h-9 items-center gap-2 rounded-lg bg-white px-3 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50';
    return (
        <div className="mb-4 space-y-3">
            <div className="min-w-0">
                <Link href="/penyusun" className="text-sm font-medium text-slate-500 hover:text-brand-800">‹ Penyusun layanan</Link>
                <div className="mt-1 flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-bold tracking-tight text-slate-900">{name}</h1>
                    {readOnly ? <Badge tone={version.status === 'published' ? 'green' : 'slate'}>{version.status === 'published' ? 'Aktif' : `Lama (v${version.number})`}</Badge> : <Badge tone="amber">Draf</Badge>}
                    <span className={cn('text-xs font-medium text-amber-700', !dirty && 'invisible')}>Belum disimpan</span>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex rounded-lg bg-slate-200/70 p-0.5">
                    <button onClick={() => onView('alur')} className={seg(view === 'alur')}><Workflow className="size-4" /> Alur</button>
                    <button onClick={() => onView('kartu')} className={seg(view === 'kartu')}><LayoutList className="size-4" /> Formulir layanan</button>
                </div>
                <div className={cn('mr-auto flex rounded-lg bg-slate-200/70 p-0.5', view !== 'alur' && 'invisible')}>
                    {diagramOn && <button onClick={() => onMode('diagram')} className={seg(mode === 'diagram')}><GitBranch className="size-4" /> Editor diagram</button>}
                    <button onClick={() => onMode('kolom')} className={seg(mode === 'kolom')}><Columns3 className="size-4" /> Ringkasan</button>
                </div>
                <select value={version.id} onChange={(e) => router.get(`/penyusun/${service.id}/versi/${e.target.value}`)} className="h-9 rounded-lg bg-white px-2 text-sm ring-1 ring-slate-200" aria-label="Versi">
                    {versions.map((v) => <option key={v.id} value={v.id}>{v.status === 'draft' ? 'Draf' : v.status === 'published' ? `Aktif (sejak ${formatDate(v.published_at)})` : `Lama v${v.number}`}</option>)}
                </select>
                <Button variant="secondary" size="md" onClick={onTestRun}><PlayCircle /> Uji jalan</Button>
                <a href={`${base}/ekspor`} className={linkBtn}><Download className="size-4" /> Ekspor</a>
                <Slot name="builder.toolbar" />
                {readOnly ? (
                    <Button onClick={() => router.post(`${base}/draf`)}>Buat draf dari versi ini</Button>
                ) : (
                    <>
                        <Button variant="secondary" onClick={() => fileRef.current?.click()}><Upload /> Impor</Button>
                        <input ref={fileRef} type="file" accept="application/json,.json" className="hidden" onChange={(e) => e.target.files?.[0] && router.post(`${base}/impor`, { file: e.target.files[0] }, { forceFormData: true })} />
                        <Button variant="secondary" onClick={onSave} disabled={!dirty}><Save /> Simpan draf</Button>
                        {/* UB-10: draf boleh disimpan walau belum lolos pemeriksaan; jumlah masalah tampil di dekat tombol Terbitkan. */}
                        {issueCount > 0 && <span className="text-xs font-medium text-rose-700">{issueCount} hal perlu diperbaiki sebelum terbit</span>}
                        <Button variant="accent" onClick={onPublish} disabled={issueCount > 0}><Rocket /> Terbitkan</Button>
                    </>
                )}
            </div>
        </div>
    );
}
