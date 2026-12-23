import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';

export interface PushState { enabled: boolean; email: boolean; devices: number; users: number; secure: boolean }

/** Sakelar notifikasi perangkat dan email cadangan (docs/14 §4). */
export function NotificationSettings({ push, mailReady }: { push: PushState; mailReady: boolean }) {
    const save = (patch: { push?: boolean; email?: boolean }) => router.put('/admin/notifikasi', patch, { preserveScroll: true });
    return (
        <>
            <Card>
                <CardHeader title="Notifikasi perangkat" description="Kabar muncul di HP atau komputer walau portal tidak dibuka." action={<Switch checked={push.enabled} onCheckedChange={(v) => save({ push: v })} label="Notifikasi perangkat" />} />
                <CardBody className="space-y-3 text-sm text-slate-600">
                    {push.enabled ? (
                        <>
                            <p>{push.users ? `${push.users} pengguna menerimanya di ${push.devices} perangkat.` : 'Belum ada pengguna yang mengizinkan. Ajakan tampil di beranda mereka.'}</p>
                            <Button variant="secondary" size="sm" onClick={() => router.post('/admin/notifikasi/uji', {}, { preserveScroll: true })}>Kirim uji ke perangkat saya</Button>
                        </>
                    ) : <p>Isinya hanya jenis kabar, nomor tiket, dan nama layanan. Di iPhone, portal harus dipasang ke layar utama dulu.</p>}
                    {!push.secure && <p className="rounded-xl bg-[#FCF1DC] px-3 py-2 text-[#7A4A06]">Alamat ini belum HTTPS. Peramban menolak notifikasi sampai portal dibuka lewat HTTPS.</p>}
                </CardBody>
            </Card>
            <Card>
                <CardHeader title="Email cadangan" description="Untuk pengguna tanpa notifikasi perangkat, hanya kejadian penting." action={<Switch checked={push.email} disabled={!mailReady && !push.email} onCheckedChange={(v) => save({ email: v })} label="Email cadangan" />} />
                {!mailReady && <CardBody><p className="text-sm text-slate-600">Isi server pengirim dulu.</p></CardBody>}
            </Card>
        </>
    );
}
