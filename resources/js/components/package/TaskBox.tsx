import { Field, Input, Textarea } from '@/components/ui/form';
import { Switch } from '@/components/ui/switch';

/** Kotak tengah editor tugas tim: nama, penjelasan singkat, dan status aktif. */
export function TaskBox({ name, description, active, onName, onDescription, onActive, readOnly }: {
    name: string; description: string; active: boolean; onName: (v: string) => void; onDescription: (v: string) => void; onActive: (v: boolean) => void; readOnly: boolean;
}) {
    return (
        <fieldset disabled={readOnly} className="space-y-3 rounded-2xl bg-brand-50 p-4 ring-2 ring-brand-700">
            <Field label="Nama tugas"><Input value={name} className="font-semibold" onChange={(e) => onName(e.target.value)} /></Field>
            <Field label="Penjelasan" hint="Tampil di penyusun layanan dan saat OPD memilih item."><Textarea rows={3} value={description} onChange={(e) => onDescription(e.target.value)} /></Field>
            <div className="flex items-center justify-between gap-3 text-sm text-slate-700"><span>Tugas aktif</span><Switch checked={active} onCheckedChange={onActive} disabled={readOnly} /></div>
        </fieldset>
    );
}
