import { FileCheck2 } from 'lucide-react';
import { Field, FileInput, Input, Textarea } from '@/components/ui/form';

export interface OutputDef { key: string; label: string; required?: boolean; official?: boolean }
/** Isian kiriman di formulir dialog, per kunci hasil kerja (sesuai App\Http\Requests\StageOutputInput). */
export interface OutputForm { outputs: Record<string, File>; output_links: Record<string, string>; output_texts: Record<string, string> }

export const emptyOutputs = (draft?: { links?: Record<string, string>; texts?: Record<string, string> } | null): OutputForm =>
    ({ outputs: {}, output_links: { ...(draft?.links ?? {}) }, output_texts: { ...(draft?.texts ?? {}) } });

export const outputsMissing = (defs: OutputDef[], v: OutputForm) =>
    defs.some((o) => o.required && !v.outputs[o.key] && !v.output_links[o.key]?.trim() && !v.output_texts[o.key]?.trim());

/**
 * Kiriman tim: berkas, tautan, atau tulisan, apa pun bentuknya. Berkas dan tautan bertanda lampiran resmi ikut hasil akhir
 * dan terbaca OPD setelah hasil terbit; tulisan hanya dibaca tim.
 */
export function OutputFields({ outputs, value, errors, onChange, title = 'Hasil kerja tim' }: {
    outputs: OutputDef[]; value: OutputForm; errors: Record<string, string>; onChange: (patch: Partial<OutputForm>) => void; title?: string;
}) {
    const setFile = (key: string, f: File | null) => {
        const { [key]: _old, ...rest } = value.outputs;
        onChange({ outputs: f ? { ...rest, [key]: f } : rest });
    };
    // Kiriman bebas (StageOutputs::EXTRA di server) jarang dipakai bila tugasnya sudah punya hasil kerja, jadi dilipat.
    const extra = outputs.length > 1 ? outputs.filter((o) => o.key === 'kiriman_lain') : [];
    const field = (o: OutputDef) => (
        <Field key={o.key} label={o.label} required={o.required} error={errors[`outputs.${o.key}`] ?? errors[`output_links.${o.key}`] ?? errors[`output_texts.${o.key}`]}
            hint={o.official ? 'Berkas dan tautan ikut hasil akhir dan terbaca OPD setelah hasil terbit. Tulisan hanya dibaca tim.' : 'Untuk tim yang membutuhkannya; tidak terlihat OPD.'}>
            <div className="space-y-2">
                <FileInput file={value.outputs[o.key] ?? null} onFile={(f) => setFile(o.key, f)} />
                <Input type="url" aria-label={`Tautan ${o.label}`} placeholder="atau tautan (https://)" value={value.output_links[o.key] ?? ''} onChange={(e) => onChange({ output_links: { ...value.output_links, [o.key]: e.target.value } })} />
                <Textarea rows={2} aria-label={`Tulisan ${o.label}`} placeholder="atau tulis di sini" value={value.output_texts[o.key] ?? ''} onChange={(e) => onChange({ output_texts: { ...value.output_texts, [o.key]: e.target.value } })} />
            </div>
        </Field>
    );
    return (
        <section className="space-y-3 rounded-xl bg-emerald-50/60 p-4 ring-1 ring-emerald-200">
            <p className="flex items-center gap-1.5 text-xs font-semibold text-emerald-800"><FileCheck2 className="size-3.5" /> {title}</p>
            {outputs.filter((o) => !extra.includes(o)).map(field)}
            {extra.map((o) => (
                <details key={o.key} open={!!(value.output_links[o.key] || value.output_texts[o.key]) || undefined}>
                    <summary className="cursor-pointer text-sm font-medium text-emerald-900">Tambah kiriman lain</summary>
                    <div className="mt-2">{field(o)}</div>
                </details>
            ))}
        </section>
    );
}
