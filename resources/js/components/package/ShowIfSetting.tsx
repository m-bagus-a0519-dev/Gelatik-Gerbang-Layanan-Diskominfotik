import { Field, Select } from '@/components/ui/form';
import type { CardComponent } from '@/types';

/** Pengaturan isian bersyarat (F-7): tampilkan isian ini hanya bila isian ya/tidak atau pilihan lain bernilai tertentu. */
export function ShowIfSetting({ c, siblings, onChange }: { c: CardComponent; siblings: CardComponent[]; onChange: (patch: Partial<CardComponent>) => void }) {
    const sources = siblings.filter((x) => x.key !== c.key && ['toggle', 'choice', 'multi'].includes(x.type));
    if (!sources.length && !c.show_if) return null;
    const src = sources.find((x) => x.key === c.show_if?.key);
    const values: { v: string | boolean; label: string }[] = src?.type === 'toggle'
        ? [{ v: true, label: 'Ya' }, { v: false, label: 'Tidak' }]
        : (src?.options ?? []).map((o) => ({ v: o, label: o }));
    return (
        <div className="space-y-2">
            <Field label="Kapan ditampilkan"><Select value={c.show_if?.key ?? ''} onChange={(e) => {
                const s = sources.find((x) => x.key === e.target.value);
                onChange({ show_if: s ? { key: s.key, value: s.type === 'toggle' ? true : (s.options ?? [''])[0] } : null });
            }}>
                <option value="">Selalu tampil</option>
                {sources.map((x) => <option key={x.key} value={x.key}>Bila "{x.label || 'pertanyaan tanpa tulisan'}" dijawab…</option>)}
            </Select></Field>
            {src && (
                <Select value={String(c.show_if?.value)} aria-label="Nilai pemicu"
                    onChange={(e) => onChange({ show_if: { key: src.key, value: values.find((x) => String(x.v) === e.target.value)?.v ?? e.target.value } })}>
                    {values.map((x) => <option key={String(x.v)} value={String(x.v)}>{x.label}</option>)}
                </Select>
            )}
        </div>
    );
}
