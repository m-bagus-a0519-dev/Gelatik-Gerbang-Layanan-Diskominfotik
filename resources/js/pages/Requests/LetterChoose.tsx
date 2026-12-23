import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, Select } from '@/components/ui/form';
import { EmptyState, PageHeader } from '@/components/ui/misc';
import Shell from '@/layouts/Shell';

/** Awal pengajuan dari surat resmi: pilih layanan dan OPD, karena isi formulir bergantung pada keduanya. */
export default function LetterChoose({ services, opds }: { services: { id: number; code: string; name: string }[]; opds: { id: number; name: string }[] }) {
    const [service, setService] = useState(services.length === 1 ? services[0].code : '');
    const [opd, setOpd] = useState('');
    return (
        <Shell title="Ajukan dari surat" active="permohonan">
            <PageHeader back={{ href: '/permohonan', label: 'Permohonan' }} title="Ajukan dari surat" description="Untuk permohonan OPD yang datang lewat surat resmi." />
            {services.length === 0 ? (
                <Card><EmptyState title="Belum ada layanan yang membuka jalur surat">Admin website bisa menyalakannya di Penyusun layanan, pada bagian Jalur pengajuan.</EmptyState></Card>
            ) : (
                <Card className="max-w-xl p-5">
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); router.get(`/ajukan-surat/${service}/${opd}`); }}>
                        <Field label="Layanan" required hint="Hanya layanan yang jalur suratnya nyala.">
                            <Select value={service} required onChange={(e) => setService(e.target.value)}>
                                <option value="">Pilih layanan</option>
                                {services.map((s) => <option key={s.id} value={s.code}>{s.name}</option>)}
                            </Select>
                        </Field>
                        <Field label="Perangkat daerah (OPD)" required>
                            <Select value={opd} required onChange={(e) => setOpd(e.target.value)}>
                                <option value="">Pilih OPD</option>
                                {opds.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                            </Select>
                        </Field>
                        <div className="flex justify-end"><Button type="submit" disabled={!service || !opd}>Lanjut</Button></div>
                    </form>
                </Card>
            )}
        </Shell>
    );
}
