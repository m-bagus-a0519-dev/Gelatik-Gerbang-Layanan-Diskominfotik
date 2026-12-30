import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { Button, buttonClass } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, FileInput } from '@/components/ui/form';

/** Ekspor dan impor susunan layanan antar portal (docs/27): layanan beserta tim, tugas tim, dan template dokumennya. */

interface Row { code: string; name: string; exists: boolean; has_draft?: boolean; deleted?: boolean }
interface Preview { exported_at: string | null; portal: string | null; services: Row[]; teams: Row[]; packages: Row[]; templates: number }

const toggle = <T,>(list: T[], v: T, on: boolean) => (on ? [...list, v] : list.filter((x) => x !== v));

export function ExportDialog({ services, onClose }: { services: { id: number; name: string; active_version?: number | null }[]; onClose: () => void }) {
    const [ids, setIds] = useState(services.map((s) => s.id));
    const all = ids.length === services.length;
    const href = '/penyusun/bundel' + (all ? '' : '?' + ids.map((i) => `layanan[]=${i}`).join('&'));
    return (
        <Dialog open onOpenChange={onClose} title="Ekspor layanan" description="Satu berkas ZIP untuk dipindahkan ke portal lain. Tim, tugas tim, dan template dokumennya ikut."
            footer={<>
                <Button variant="ghost" onClick={onClose}>Batal</Button>
                {ids.length ? <a href={href} download onClick={() => setTimeout(onClose, 300)} className={buttonClass({})}><Download /> Unduh ZIP</a> : <Button disabled>Unduh ZIP</Button>}
            </>}>
            <div className="space-y-4">
                <Checkbox checked={all} onChange={(v) => setIds(v ? services.map((s) => s.id) : [])} label="Semua layanan" />
                <div className="space-y-3 border-t border-slate-100 pt-4">
                    {services.map((s) => (
                        <Checkbox key={s.id} checked={ids.includes(s.id)} onChange={(v) => setIds(toggle(ids, s.id, v))} label={s.name}
                            description={s.active_version ? `Versi terbit ${s.active_version}` : 'Belum terbit, drafnya yang dibawa'} />
                    ))}
                </div>
                <p className="text-sm text-slate-500">Akun, anggota tim, dan permohonan tidak ikut.</p>
            </div>
        </Dialog>
    );
}

export function ImportDialog({ onClose }: { onClose: () => void }) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [picked, setPicked] = useState<string[]>([]);
    const [updateTasks, setUpdateTasks] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const check = async (f: File | null) => {
        setFile(f);
        setPreview(null);
        setError(null);
        if (!f) return;
        setBusy(true);
        try {
            const body = new FormData();
            body.append('file', f);
            const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
            const res = await fetch('/penyusun/bundel/periksa', { method: 'POST', credentials: 'same-origin', body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message);
            setPreview(data);
            setPicked(data.services.filter((s: Row) => !s.exists).map((s: Row) => s.code));
        } catch (e) {
            setError((e instanceof Error && e.message) || 'Berkas tidak bisa diperiksa. Coba lagi.');
        } finally {
            setBusy(false);
        }
    };
    const submit = () => router.post('/penyusun/bundel', { file, services: picked, update_tasks: updateTasks }, {
        forceFormData: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => setError(Object.values(e)[0]), onSuccess: onClose,
    });
    const fresh = (rows: Row[]) => rows.filter((r) => !r.exists);
    const oldTasks = preview?.packages.filter((p) => p.exists) ?? [];

    return (
        <Dialog open onOpenChange={onClose} title="Impor layanan" description="Layanan masuk sebagai draf. Tidak ada yang berubah untuk OPD sampai Anda menerbitkannya."
            footer={<><Button variant="ghost" onClick={onClose}>Batal</Button><Button disabled={!preview || busy || (!picked.length && !updateTasks)} onClick={submit}>{busy ? 'Memproses…' : 'Impor'}</Button></>}>
            <div className="space-y-5">
                <FileInput file={file} onFile={check} accept=".zip" types="ZIP hasil ekspor layanan" />
                {error && <p role="alert" className="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">{error}</p>}
                {preview && (
                    <>
                        <div className="space-y-3">
                            <p className="text-sm font-semibold text-slate-900">Layanan yang diambil</p>
                            {preview.services.map((s) => (
                                <Checkbox key={s.code} checked={picked.includes(s.code)} onChange={(v) => setPicked(toggle(picked, s.code, v))} label={s.name}
                                    description={s.deleted ? 'Ada di Layanan terhapus. Pulihkan dulu bila ingin mengimpornya' : !s.exists ? 'Baru' : s.has_draft ? 'Sudah ada. Drafnya di portal ini akan diganti' : 'Sudah ada. Masuk sebagai draf versi baru'} />
                            ))}
                        </div>
                        <div className="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                            <p>{fresh(preview.teams).length} tim baru dan {fresh(preview.packages).length} tugas tim baru akan dibuat.</p>
                            {fresh(preview.teams).length > 0 && <p className="mt-1">Tim baru belum punya anggota. Tambahkan di Akun pengguna sebelum menerbitkan layanannya.</p>}
                        </div>
                        {oldTasks.length > 0 && (
                            <Checkbox checked={updateTasks} onChange={setUpdateTasks} label={`Perbarui ${oldTasks.length} tugas tim yang sudah ada`}
                                description="Isinya ditimpa dengan isi berkas. Tanpa centang, tugas tim di portal ini dibiarkan." />
                        )}
                    </>
                )}
            </div>
        </Dialog>
    );
}
