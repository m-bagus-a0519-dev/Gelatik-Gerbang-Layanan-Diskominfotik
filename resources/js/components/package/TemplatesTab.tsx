import { useForm } from '@inertiajs/react';
import { Download, FileUp } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FileInput, Input } from '@/components/ui/form';
import { FormDialog } from '@/components/ui/form-dialog';
import { ListCard } from '@/components/ui/list-card';
import type { TemplateDef } from './types';

/** Tab "Template dokumen": daftar template tim, unggah baru, dan unggah versi baru (versi lama tetap tersimpan). */
export function TemplatesTab({ pkgId, templates, readOnly }: { pkgId: number; templates: TemplateDef[]; readOnly?: boolean }) {
    const [open, setOpen] = useState<{ replace?: number } | null>(null);
    return (
        <>
            <ListCard title="Template dokumen tim" description="OPD mengunduh template, mengisi, lalu mengunggah kembali di formulir. Versi baru tidak mengubah formulir yang sudah tampil."
                action={readOnly ? undefined : <Button size="sm" onClick={() => setOpen({})}><FileUp /> Unggah template</Button>}
                empty={<p className="text-sm text-slate-500">Belum ada template.</p>}>
                {templates.map((t) => (
                    <li key={t.id} className="flex items-center gap-3 px-5 py-3">
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium text-slate-900">{t.name} <span className="text-xs font-normal text-slate-400">v{t.version}</span></p>
                            <p className="truncate text-xs text-slate-500">{t.file}</p>
                        </div>
                        <a href={t.url} className="rounded-lg p-2 text-brand-800 hover:bg-brand-50" aria-label="Unduh"><Download className="size-4" /></a>
                        {!readOnly && <Button variant="ghost" size="sm" onClick={() => setOpen({ replace: t.id })}>Versi baru</Button>}
                    </li>
                ))}
            </ListCard>
            {open && <TemplateDialog pkgId={pkgId} replace={open.replace} name={templates.find((t) => t.id === open.replace)?.name} onClose={() => setOpen(null)} />}
        </>
    );
}

function TemplateDialog({ pkgId, replace, name, onClose }: { pkgId: number; replace?: number; name?: string; onClose: () => void }) {
    const form = useForm<{ name: string; file: File | null; replace_id?: number }>({ name: name ?? '', file: null, replace_id: replace });
    return (
        <FormDialog onClose={onClose} title={replace ? 'Unggah versi baru template' : 'Unggah template'} submitLabel="Unggah" icon={<FileUp />}
            processing={form.processing} disabled={!form.data.file || !form.data.name}
            onSubmit={() => form.post(`/paket/${pkgId}/template`, { forceFormData: true, onSuccess: onClose })}>
            <div className="space-y-4">
                <Field label="Nama template" required error={form.errors.name}><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field label="Berkas (DOCX, XLSX, ODT, PDF)" required error={form.errors.file}>
                    <FileInput types="DOCX, XLSX, ODT, ODS, PDF" accept=".doc,.docx,.xls,.xlsx,.odt,.ods,.pdf" onFile={(f) => form.setData('file', f)} />
                </Field>
            </div>
        </FormDialog>
    );
}
