import { ApplyForm, type ApplyFormProps } from '@/components/apply/ApplyForm';
import { PageHeader } from '@/components/ui/misc';
import Shell from '@/layouts/Shell';

/** Formulir pengajuan dari surat resmi: formulir layanan yang sama dengan OPD, ditambah langkah surat dan kontak. */
export default function LetterForm({ opd, ...p }: ApplyFormProps & { opd: { id: number; name: string } }) {
    return (
        <Shell title={`Ajukan dari surat: ${p.service.name}`} active="permohonan">
            <PageHeader back={{ href: '/ajukan-surat', label: 'Ganti layanan atau OPD' }} title={p.service.name} description={`Atas nama ${opd.name}, dari surat resmi.`} />
            <ApplyForm {...p} letter action={`/ajukan-surat/${p.service.code}/${opd.id}`} />
        </Shell>
    );
}
