import { isDisplay } from '@/types';
import { boxTitle, type Flow } from './types';

/** Langkah 5, "Yang dilihat OPD": isi formulir pengajuan, lalu formulir tiap kotak OPD di tengah alur menurut letaknya. */
export function OpdView({ flow }: { flow: Flow }) {
    const forms = flow.nodes.filter((b) => (b.kind === 'start' || b.kind === 'opd') && !b.auto)
        .sort((a, b) => Number(b.kind === 'start') - Number(a.kind === 'start') || a.x - b.x || a.y - b.y)
        .map((b) => ({ id: b.id, kind: b.kind, title: boxTitle(b), labels: (b.form?.components ?? []).filter((c) => !isDisplay(c)).map((c) => c.label).filter(Boolean) }));
    return (
        <ul className="space-y-1.5 text-sm text-slate-600">
            {forms.map((f) => (
                <li key={f.id}>
                    {f.kind === 'start'
                        ? f.labels.length ? `Formulir pengajuan berisi: ${f.labels.join(', ')}.` : 'OPD langsung mengajukan judul permohonan tanpa kolom tambahan di awal.'
                        : <><span className="font-medium text-slate-800">Di tengah alur, "{f.title}":</span> {f.labels.length ? `${f.labels.join(', ')}.` : 'belum ada pertanyaan.'}</>}
                </li>
            ))}
        </ul>
    );
}
