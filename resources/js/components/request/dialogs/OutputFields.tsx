import { FileCheck2 } from 'lucide-react';
import { Field, FileInput, Input } from '@/components/ui/form';

/**
 * Keluaran paket yang dilampirkan saat tahap selesai (berkas atau tautan). Keluaran bertanda lampiran resmi ikut hasil
 * resmi fase dan terbaca OPD setelah hasil terbit; selebihnya hanya untuk tim berikutnya yang membutuhkannya.
 */
export function OutputFields({ outputs, files, links, errors, onFile, onLink }: {
    outputs: { key: string; label: string; required?: boolean; official?: boolean }[];
    files: Record<string, File>; links: Record<string, string>; errors: Record<string, string>;
    onFile: (key: string, f: File | null) => void; onLink: (key: string, v: string) => void;
}) {
    return (
        <section className="space-y-3 rounded-xl bg-emerald-50/60 p-4 ring-1 ring-emerald-200">
            <p className="flex items-center gap-1.5 text-xs font-semibold text-emerald-800"><FileCheck2 className="size-3.5" /> Hasil kerja tim</p>
            {outputs.map((o) => (
                <Field key={o.key} label={o.label} required={o.required} error={errors[`outputs.${o.key}`] ?? errors[`output_links.${o.key}`]}
                    hint={o.official ? 'Ikut hasil akhir sebagai lampiran dan terbaca OPD setelah hasil terbit.' : 'Untuk tim yang membutuhkannya; tidak terlihat OPD.'}>
                    <div className="space-y-2">
                        <FileInput file={files[o.key] ?? null} onFile={(f) => onFile(o.key, f)} />
                        <Input type="url" placeholder="atau tautan (https://)" value={links[o.key] ?? ''} onChange={(e) => onLink(o.key, e.target.value)} />
                    </div>
                </Field>
            ))}
        </section>
    );
}
