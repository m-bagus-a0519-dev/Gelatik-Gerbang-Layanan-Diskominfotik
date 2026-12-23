import { useBrand } from '@/components/Brand';
import { router, usePage } from '@inertiajs/react';
import { Bell, LogOut, MonitorSmartphone } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import AppLayout from '@/layouts/AppLayout';
import PortalLayout from '@/layouts/PortalLayout';
import { timeAgo } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Device { id: number; name: string; app: string | null; current: boolean; last_seen_at: string; created_at: string; push: boolean }

/** Perangkat yang tetap masuk dengan akun ini; bisa dikeluarkan dari jauh (docs/14 §7). */
export default function Devices({ devices, days }: { devices: Device[]; days: number }) {
    const { name } = useBrand();
    const opd = usePage<SharedProps>().props.auth!.user.role === 'opd';
    const Layout = opd ? PortalLayout : AppLayout;
    return (
        <Layout title="Perangkat yang masuk" active="perangkat">
            <PageHeader title="Perangkat yang masuk" description={`Aplikasi yang dipasang di HP atau komputer tetap masuk ${days} hari sejak terakhir dipakai. Peramban biasa keluar sendiri setelah lama tidak dipakai.`} />
            <Card>
                {devices.length ? (
                    <ul className="divide-y divide-slate-100">
                        {devices.map((d) => (
                            <li key={d.id} className="flex flex-wrap items-center gap-3 px-5 py-4">
                                <MonitorSmartphone className="size-5 shrink-0 text-brand-700" />
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-slate-900">{d.name}{d.app && <span className="font-normal text-slate-500"> · {d.app}</span>}</p>
                                    <p className="flex flex-wrap items-center gap-x-2 text-sm text-slate-500">Terakhir dipakai {timeAgo(d.last_seen_at)}{d.push && <span className="inline-flex items-center gap-1"><Bell className="size-3.5" /> menerima notifikasi</span>}</p>
                                </div>
                                {d.current ? <Badge tone="green">Perangkat ini</Badge> : (
                                    <Button variant="secondary" size="sm" onClick={() => router.delete(`/akun/perangkat/${d.id}`, { preserveScroll: true })}><LogOut /> Keluarkan</Button>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : <EmptyState icon={<MonitorSmartphone />} title="Belum ada perangkat yang diingat">Pasang {name} ke layar utama, lalu masuk dari sana.</EmptyState>}
            </Card>
        </Layout>
    );
}
