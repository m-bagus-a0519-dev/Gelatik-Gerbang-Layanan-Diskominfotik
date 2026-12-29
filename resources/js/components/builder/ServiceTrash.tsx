import { router } from '@inertiajs/react';
import { RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { formatDate } from '@/lib/utils';

/** Hapus dan pulihkan layanan (docs/28 R1a): layanan terhapus tidak tampil ke OPD, permohonannya tetap berjalan. */
export interface DeletedService { id: number; name: string; requests_count: number; deleted_at: string }

export function DeleteServiceDialog({ service, onClose }: { service: { id: number; name: string; running_count: number; waiting_intakes: number }; onClose: () => void }) {
    const [busy, setBusy] = useState(false);
    return (
        <Dialog open onOpenChange={onClose} size="sm" title={`Hapus ${service.name}?`}
            footer={<><Button variant="ghost" onClick={onClose}>Batal</Button>
                <Button variant="danger" disabled={busy} onClick={() => router.delete(`/penyusun/${service.id}`, { preserveScroll: true, onStart: () => setBusy(true), onSuccess: onClose, onFinish: () => setBusy(false) })}><Trash2 /> Hapus layanan</Button></>}>
            <ul className="list-disc space-y-1.5 pl-5 text-sm text-slate-600">
                <li>OPD tidak bisa mengajukan layanan ini lagi.</li>
                <li>{service.running_count ? `${service.running_count} permohonan yang sedang berjalan tetap dikerjakan sampai selesai.` : 'Tidak ada permohonan yang sedang berjalan.'}</li>
                {service.waiting_intakes > 0 && <li>{service.waiting_intakes} titipan berkas belum menjadi permohonan dan tidak bisa dilanjutkan.</li>}
                <li>Layanan bisa dipulihkan kapan saja dari Layanan terhapus.</li>
            </ul>
        </Dialog>
    );
}

export function DeletedServices({ services }: { services: DeletedService[] }) {
    if (!services.length) return null;
    return (
        <details className="mt-6">
            <summary className="cursor-pointer text-sm font-semibold text-slate-700">Layanan terhapus ({services.length})</summary>
            <Card className="mt-3">
                <ul className="divide-y divide-slate-100">
                    {services.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center gap-3 px-5 py-3">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium text-slate-800">{s.name}</p>
                                <p className="text-sm text-slate-500">Dihapus {formatDate(s.deleted_at)} · {s.requests_count} permohonan</p>
                            </div>
                            <Button variant="secondary" size="sm" onClick={() => router.post(`/penyusun/${s.id}/pulihkan`, {}, { preserveScroll: true })}><RotateCcw /> Pulihkan</Button>
                        </li>
                    ))}
                </ul>
            </Card>
        </details>
    );
}
