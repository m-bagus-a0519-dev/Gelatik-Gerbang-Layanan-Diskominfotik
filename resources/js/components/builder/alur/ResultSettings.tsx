import { Field, Input, Select } from '@/components/ui/form';
import type { FlowBox } from './types';

/** Pengaturan penutup bagian sebelum kotak ini: nama hasil dan status inventaris setelah selesai. */
export function ResultSettings({ box, inventoryStatuses, onChange }: { box: FlowBox; inventoryStatuses: string[]; onChange: (patch: Partial<FlowBox>) => void }) {
    return (
        <>
            <Field label="Nama hasil yang diterima OPD"><Input value={box.result_label ?? ''} placeholder="Hasil akhir" onChange={(e) => onChange({ result_label: e.target.value })} /></Field>
            <Field label="Status inventaris sesudah selesai">
                <Select value={box.inventory_status ?? ''} onChange={(e) => onChange({ inventory_status: e.target.value || undefined })}>
                    <option value="">Tidak diubah</option>
                    {inventoryStatuses.map((s) => <option key={s} value={s}>{s}</option>)}
                </Select>
            </Field>
        </>
    );
}
