import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input, Textarea } from '@/components/ui/form';

export interface WorkingDays { stalled_days: number; holidays: string[] }

/** Batas tertahan bawaan dan hari libur (docs/14 §8). Sabtu dan Minggu selalu dilewati. */
export function WorkingDaysCard({ value }: { value: WorkingDays }) {
    const form = useForm({ stalled_days: String(value.stalled_days), holidays: value.holidays.join('\n') });
    const errors = form.errors as Record<string, string>;
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, holidays: d.holidays.split(/[\s,]+/).filter(Boolean) }) as never);
        form.put('/admin/hari-kerja', { preserveScroll: true });
    };
    return (
        <Card>
            <CardHeader title="Hari kerja" description="Dipakai untuk batas tertahan, rata-rata lama pengerjaan, dan perkiraan. Sabtu dan Minggu tidak dihitung." />
            <CardBody>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-[200px_minmax(0,1fr)_auto] sm:items-end">
                    <Field label="Batas tertahan (hari kerja)" hint="Bisa diatur lain per layanan." error={errors.stalled_days}><Input type="number" min={1} max={90} value={form.data.stalled_days} onChange={(e) => form.setData('stalled_days', e.target.value)} /></Field>
                    <Field label="Hari libur" hint="Satu tanggal per baris, mis. 2027-01-01." error={Object.entries(errors).find(([k]) => k.startsWith('holidays'))?.[1]}><Textarea rows={3} value={form.data.holidays} onChange={(e) => form.setData('holidays', e.target.value)} /></Field>
                    <Button type="submit" disabled={form.processing || !form.isDirty}><Save /> Simpan</Button>
                </form>
            </CardBody>
        </Card>
    );
}
