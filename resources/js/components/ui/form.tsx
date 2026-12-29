import { usePage } from '@inertiajs/react';
import { FileText, UploadCloud } from 'lucide-react';
import { forwardRef, useRef, useState, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn, fileSize } from '@/lib/utils';
import type { SharedProps } from '@/types';

const base = 'w-full rounded-lg border-0 bg-white px-3 text-sm text-slate-900 ring-1 ring-inset ring-slate-200 placeholder:text-slate-400 focus:ring-2 focus:ring-brand-500 focus:outline-none disabled:bg-slate-50 disabled:text-slate-500';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(({ className, ...p }, ref) => (
    <input ref={ref} className={cn(base, 'h-9', className)} {...p} />
));
Input.displayName = 'Input';

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>(({ className, rows = 3, ...p }, ref) => (
    <textarea ref={ref} rows={rows} className={cn(base, 'py-2 leading-relaxed', className)} {...p} />
));
Textarea.displayName = 'Textarea';

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(({ className, children, ...p }, ref) => (
    <select ref={ref} className={cn(base, 'h-9 pr-8', className)} {...p}>
        {children}
    </select>
));
Select.displayName = 'Select';

export function Field({ label, hint, error, required, children, className }: { label?: ReactNode; hint?: ReactNode; error?: string; required?: boolean; children: ReactNode; className?: string }) {
    return (
        <label className={cn('block space-y-1.5', className)}>
            {label && (
                <span className="block text-sm font-medium text-slate-700">
                    {label}
                    {required && <span className="ml-0.5 text-rose-500">*</span>}
                </span>
            )}
            {children}
            {hint && !error && <span className="block text-xs text-slate-500">{hint}</span>}
            {error && <span data-field-error className="block text-xs font-medium text-rose-600">{error}</span>}
        </label>
    );
}

export function Checkbox({ checked, onChange, label, description }: { checked: boolean; onChange: (v: boolean) => void; label: ReactNode; description?: ReactNode }) {
    return (
        <label className="flex cursor-pointer items-start gap-3">
            <input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} className="mt-0.5 size-4 rounded border-slate-300 text-brand-700 accent-brand-800" />
            <span>
                <span className="block text-sm font-medium text-slate-800">{label}</span>
                {description && <span className="block text-xs text-slate-500">{description}</span>}
            </span>
        </label>
    );
}

/**
 * Pemilih berkas bergaya kotak unggah (pengganti "Choose File" bawaan peramban). Berkas melebihi batas unggah server
 * ditolak di peramban dengan pesan, sehingga tidak berakhir di galat 413.
 */
export function FileInput({ onFile, accept, types = 'PDF, DOCX, XLSX, gambar', file: controlled, maxKb }: {
    onFile: (f: File | null) => void; accept?: string; types?: string; file?: File | null; maxKb?: number;
}) {
    const ref = useRef<HTMLInputElement>(null);
    const shared = usePage<SharedProps>().props.upload;
    // Batas khusus (mis. logo) bila lebih kecil dari batas unggah umum.
    const upload = maxKb && (!shared || maxKb < shared.max_kb)
        ? { max_kb: maxKb, label: maxKb >= 1024 ? `${Math.round((maxKb / 1024) * 10) / 10} MB` : `${maxKb} KB` }
        : shared;
    const [own, setOwn] = useState<File | null>(null);
    const [tooBig, setTooBig] = useState<string | null>(null);
    const file = controlled !== undefined ? controlled : own;
    const pick = (f: File | null) => {
        // UB-1: jenis berkas diperiksa saat dipilih (juga untuk berkas yang diseret), bukan baru saat dikirim.
        const exts = accept?.split(',').map((x) => x.trim().toLowerCase()).filter((x) => x.startsWith('.')) ?? [];
        if (f && exts.length && !exts.some((x) => f.name.toLowerCase().endsWith(x))) {
            setTooBig(`${f.name} tidak bisa dipakai. Isian ini hanya menerima ${types}.`);
            if (ref.current) ref.current.value = '';
            return;
        }
        if (f && upload && f.size > upload.max_kb * 1024) {
            setTooBig(`${f.name} berukuran ${fileSize(f.size)}, melebihi batas ${upload.label}.`);
            if (ref.current) ref.current.value = '';
            return;
        }
        setTooBig(null);
        setOwn(f);
        onFile(f);
    };

    return (
        <div className="space-y-1">
            <button type="button" onClick={() => ref.current?.click()}
                className={cn(
                    'flex w-full items-center gap-3 rounded-xl border border-dashed px-4 py-3 text-left transition-colors',
                    file ? 'border-emerald-300 bg-emerald-50/50' : 'border-slate-300 bg-slate-50/60 hover:border-brand-400 hover:bg-brand-50/40',
                )}>
                {file ? <FileText className="size-5 shrink-0 text-emerald-600" /> : <UploadCloud className="size-5 shrink-0 text-slate-400" />}
                <span className="min-w-0 flex-1 text-sm">
                    {file ? (
                        <>
                            <span className="block truncate font-medium text-slate-800">{file.name}</span>
                            <span className="text-xs text-slate-500">{fileSize(file.size)} · klik untuk mengganti</span>
                        </>
                    ) : (
                        <span className="text-slate-600">Pilih berkas <span className="text-slate-400">({types} — maks. {upload?.label ?? '20 MB'})</span></span>
                    )}
                </span>
            </button>
            <input ref={ref} type="file" accept={accept} className="hidden" onChange={(e) => pick(e.target.files?.[0] ?? null)} />
            {tooBig && <p className="text-xs font-medium text-rose-600">{tooBig}</p>}
        </div>
    );
}
