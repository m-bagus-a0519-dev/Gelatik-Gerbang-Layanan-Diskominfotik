import { ApplyForm, type ApplyFormProps } from '@/components/apply/ApplyForm';
import { PageHeader } from '@/components/ui/misc';
import PortalLayout from '@/layouts/PortalLayout';

/** Halaman pengajuan layanan oleh OPD; formulirnya di components/apply/ApplyForm. */
export default function Apply(p: ApplyFormProps) {
    return (
        <PortalLayout title={`Ajukan ${p.service.name}`} active="layanan">
            <PageHeader back={{ href: '/layanan', label: 'Katalog layanan' }} title={p.service.name} description={p.service.description} />
            <ApplyForm {...p} action={`/layanan/${p.service.code}/ajukan`} />
        </PortalLayout>
    );
}
