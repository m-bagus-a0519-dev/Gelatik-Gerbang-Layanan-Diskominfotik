import { usePage } from '@inertiajs/react';
import { Download, Info, Lock, Paperclip } from 'lucide-react';
import { CheckGroup } from '@/components/ui/check-group';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { FileInput, Input, Textarea } from '@/components/ui/form';
import { fileSize, formatDate } from '@/lib/utils';
import type { CardComponent, SharedProps } from '@/types';
import { TableInput, TableValue } from './TableField';

/** Komponen tampilan saja: judul bagian atau teks info di dalam kartu. Null untuk komponen isian. */
export function DisplayBlock({ c }: { c: CardComponent }) {
    if (c.type === 'heading') return <h4 className="border-b border-slate-100 pt-2 pb-1 text-sm font-semibold text-slate-900">{c.label}</h4>;
    if (c.type === 'info') {
        return (
            <p className="flex gap-2 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900 ring-1 ring-sky-100">
                <Info className="mt-0.5 size-4 shrink-0" /><span className="whitespace-pre-line">{c.label}</span>
            </p>
        );
    }
    return null;
}

/** Jenis berkas yang diterima isian unggah: label untuk layar dan atribut accept peramban. */
function useAccept(c: CardComponent) {
    const types = usePage<SharedProps>().props.upload?.types ?? {};
    if (!c.accept?.length) return { label: undefined, attr: undefined };
    return { label: c.accept.join(', '), attr: c.accept.flatMap((k) => types[k] ?? []).map((e) => `.${e}`).join(',') };
}

/** Isian komponen kartu untuk OPD. Setiap jenis punya input sendiri; bantuan (hint) tampil kecil di bawahnya. */
export function ComponentInput({ c, value, file, kept, onValue, onFile, error }: {
    c: CardComponent; value: unknown; file?: File | null; kept?: { name: string; size: number }; onValue: (v: unknown) => void; onFile: (f: File | null) => void; error?: string;
}) {
    const text = (value as string) ?? '';
    const accept = useAccept(c);
    if (c.type === 'heading' || c.type === 'info') return <DisplayBlock c={c} />;
    return (
        <div className="space-y-1.5">
            <div className="flex items-baseline justify-between gap-3">
                <label className="text-sm font-medium text-slate-700">
                    {c.label}
                    {c.required && <span className="ml-0.5 text-rose-500">*</span>}
                </label>
                {c.template && (
                    <a href={c.template.url} className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-brand-700 hover:underline">
                        <Download className="size-3.5" /> Unduh template
                    </a>
                )}
            </div>
            {c.type === 'note' && <Textarea value={text} onChange={(e) => onValue(e.target.value)} rows={3} />}
            {c.type === 'text' && <Input value={text} autoComplete={c.secret ? 'off' : undefined} onChange={(e) => onValue(e.target.value)} />}
            {c.type === 'date' && <Input type="date" className="w-auto" value={text} onChange={(e) => onValue(e.target.value)} />}
            {c.type === 'time' && <Input type="time" className="w-auto" value={text} onChange={(e) => onValue(e.target.value)} />}
            {c.type === 'email' && <Input type="email" placeholder="nama@contoh.go.id" value={text} onChange={(e) => onValue(e.target.value)} />}
            {c.type === 'url' && <Input type="url" placeholder="https://" value={text} onChange={(e) => onValue(e.target.value)} />}
            {c.type === 'number' && (
                <div className="flex items-center gap-2">
                    <Input type="number" className="w-40" min={c.min ?? undefined} max={c.max ?? undefined} value={text} onChange={(e) => onValue(e.target.value)} />
                    {c.unit && <span className="text-sm text-slate-500">{c.unit}</span>}
                </div>
            )}
            {c.type === 'choice' && (
                <ChoiceGroup layout="solid" label={c.label} value={value as string | undefined} onChange={onValue} options={(c.options ?? []).map((o) => ({ value: o, label: o }))} />
            )}
            {c.type === 'multi' && <CheckGroup label={c.label} value={value as string[] | undefined} onChange={onValue} options={c.options ?? []} />}
            {c.type === 'toggle' && (
                <ChoiceGroup layout="solid" label={c.label} value={value as boolean | undefined} onChange={onValue} options={[{ value: true, label: 'Ya' }, { value: false, label: 'Tidak' }]} />
            )}
            {c.type === 'table' && <TableInput c={c} value={value} onValue={onValue} />}
            {c.type === 'upload' && kept && !file && <p className="flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-2.5 text-sm text-emerald-900 ring-1 ring-emerald-200"><Paperclip className="size-4 shrink-0" /><span className="min-w-0 truncate">{kept.name} ({fileSize(kept.size)})</span></p>}
            {c.type === 'upload' && kept && !file && <p className="text-xs text-slate-500">Sudah ada dari bot. Pilih berkas lain hanya bila ingin menggantinya.</p>}
            {c.type === 'upload' && hasFile(c.before) && <p className="text-xs text-slate-500">Berkas sebelumnya: {fileLink(c.before)}</p>}
            {c.type === 'upload' && <FileInput file={file ?? null} onFile={onFile} accept={accept.attr} types={accept.label} maxKb={c.max_kb ?? undefined} />}
            {c.secret && <p className="flex items-center gap-1 text-xs text-slate-500"><Lock className="size-3" /> Rahasia: hanya dibaca tim penerima, disembunyikan setelah langkahnya selesai.</p>}
            {c.hint && <p className="text-xs text-slate-500">{c.hint}</p>}
            {error && <p data-field-error className="text-xs font-medium text-rose-600">{error}</p>}
        </div>
    );
}

type FileValue = { name: string; url: string; size?: number };
const hasFile = (v: unknown): v is FileValue => !!v && typeof v === 'object' && 'url' in v;
const fileLink = (v: FileValue) => <a href={v.url} className="break-all font-medium text-brand-700 underline">{v.name}</a>;

/** Tampilan isian kartu yang sudah dikirim (baca saja). */
export function ComponentValue({ c }: { c: CardComponent }) {
    if (c.type === 'heading' || c.type === 'info') return <DisplayBlock c={c} />;
    const v = c.value as { name?: string; url?: string; size?: number } | string | string[] | boolean | number | null | undefined;
    let body: React.ReactNode = <span className="text-slate-400">Tidak diisi</span>;
    if (c.type === 'table' && Array.isArray(v) && v.length) {
        body = <TableValue c={c} rows={v as unknown as Record<string, string>[]} />;
    } else if (c.type === 'upload' && v && typeof v === 'object' && !Array.isArray(v) && v.url) {
        body = (
            <a href={v.url} className="inline-flex max-w-full items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-sm font-medium text-brand-800 ring-1 ring-slate-200 hover:bg-white">
                <Paperclip className="size-3.5 shrink-0" />
                <span className="truncate">{v.name}</span>
                {v.size ? <span className="shrink-0 text-xs font-normal text-slate-400">{fileSize(v.size)}</span> : null}
            </a>
        );
    } else if (Array.isArray(v) && v.length) {
        body = (
            <span className="flex flex-wrap gap-1.5">
                {(v as string[]).map((x) => <span key={x} className="rounded-md bg-white px-2 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-slate-200">{x}</span>)}
            </span>
        );
    } else if (c.type === 'toggle' && v !== null && v !== undefined) {
        body = v === true || v === '1' || v === 'true' ? 'Ya' : 'Tidak';
    } else if (c.type === 'date' && typeof v === 'string' && v) {
        body = formatDate(`${v}T00:00:00`);
    } else if (c.type === 'number' && (typeof v === 'number' || (typeof v === 'string' && v))) {
        body = <span>{String(v)}{c.unit ? ` ${c.unit}` : ''}</span>;
    } else if (c.type === 'url' && typeof v === 'string' && v) {
        body = <a href={v} target="_blank" rel="noopener noreferrer" className="break-all text-brand-700 underline">{v}</a>;
    } else if (typeof v === 'string' && v) {
        body = <span className="whitespace-pre-line">{v}</span>;
    }
    if (c.hidden) {
        body = (
            <span className="inline-flex items-center gap-1.5 text-slate-500">
                <Lock className="size-3.5" /> {c.hidden === 'expired' ? 'Rahasia, disembunyikan setelah langkahnya selesai' : 'Rahasia, hanya untuk tim penerima'}
            </span>
        );
    }
    return (
        <div className="grid gap-1 sm:grid-cols-[180px_1fr] sm:gap-4">
            <dt className="text-sm text-slate-500">
                {c.label}
                {c.verify && <span className="ml-1.5 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 ring-1 ring-amber-200">Diperiksa</span>}
                {c.verify_hint && <span className="mt-0.5 block text-xs text-amber-700">{c.verify_hint}</span>}
            </dt>
            <dd className="min-w-0 text-sm text-slate-800">
                {body}
                {c.repaired && <span className="ml-1.5 rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] font-medium text-emerald-800 ring-1 ring-emerald-200">Sudah diperbaiki</span>}
                {hasFile(c.before) && <span className="mt-1 block text-xs text-slate-500">Sebelumnya: {fileLink(c.before)}</span>}
                {(typeof c.before === 'string' || typeof c.before === 'number') && c.before !== '' && <span className="mt-1 block text-xs whitespace-pre-line text-slate-500">Sebelumnya: {c.before}</span>}
            </dd>
        </div>
    );
}
