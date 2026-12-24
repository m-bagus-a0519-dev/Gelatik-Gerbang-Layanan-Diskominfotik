import { router, usePage } from '@inertiajs/react';
import { Megaphone, Plus } from 'lucide-react';
import { useState } from 'react';
import { AnnouncementList } from '@/components/announcement/AnnouncementList';
import { CreateDialog } from '@/components/announcement/CreateDialog';
import type { AnnouncementRow } from '@/components/announcement/types';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState, PageHeader, Tabs } from '@/components/ui/misc';
import { Pagination } from '@/components/ui/pagination';
import Shell from '@/layouts/Shell';
import type { Paginated, SharedProps } from '@/types';

interface Props {
    items: Paginated<AnnouncementRow>;
    filters: { tab: string };
    canSend: boolean;
    kinds: { value: string; label: string }[];
    opds: { id: number; name: string; short: string | null }[];
    sender: string | null;
    senderTeams: { id: number; name: string }[];
}

/** Pemberitahuan kegiatan atas inisiatif dinas: tim mengirim, OPD menerima dan mengonfirmasi. */
export default function AnnouncementIndex({ items, filters, canSend, kinds, opds, sender, senderTeams = [] }: Props) {
    const role = usePage<SharedProps>().props.auth!.user.role;
    const isOpd = role === 'opd';
    const [creating, setCreating] = useState(false);
    const go = (tab: string) => router.get('/pemberitahuan', { tab }, { preserveState: true, replace: true });

    return (
        <Shell title="Pemberitahuan" active="pemberitahuan">
            <PageHeader
                title={isOpd ? 'Pemberitahuan dari dinas' : 'Pemberitahuan ke OPD'}
                description={isOpd
                    ? 'Kabar kegiatan Diskominfotik yang menyangkut Perangkat Daerah Anda, misalnya pemindaian keamanan atau pemeliharaan server.'
                    : 'Kabari OPD tentang kegiatan atas inisiatif dinas. Ini bukan permohonan: tidak ada langkah, hanya kabar dan konfirmasi diterima.'}
                actions={canSend ? <Button onClick={() => setCreating(true)}><Plus /> Pemberitahuan baru</Button> : undefined}
            />
            <Card>
                <div className="px-5 pt-3">
                    <Tabs value={filters.tab} onChange={go} items={[
                        ...(isOpd ? [] : [{ value: 'tim', label: 'Dari tim saya' }]),
                        { value: 'aktif', label: 'Masih berlaku' },
                        { value: 'semua', label: 'Semua' },
                    ]} />
                </div>
                {items.data.length ? (
                    <AnnouncementList items={items.data} internal={!isOpd} />
                ) : (
                    <EmptyState icon={<Megaphone />} title="Belum ada pemberitahuan">
                        {isOpd ? 'Pemberitahuan dari dinas untuk OPD Anda akan tampil di sini.' : 'Pemberitahuan yang dikirim tim akan tampil di sini.'}
                    </EmptyState>
                )}
                <Pagination page={items} />
            </Card>
            {creating && <CreateDialog kinds={kinds} opds={opds} sender={sender} senderTeams={senderTeams} onClose={() => setCreating(false)} />}
        </Shell>
    );
}
