import { ChevronUp, Lock, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ComponentRow } from '@/components/package/ComponentRow';
import { move, patchAt, type TemplateDef } from '@/components/package/types';
import { Badge } from '@/components/ui/badge';
import { CheckGroup } from '@/components/ui/check-group';
import { Field, Input, Select } from '@/components/ui/form';
import { componentLabel } from '@/lib/utils';
import type { CardComponent, ComponentType } from '@/types';
import type { FormDef } from './types';

const PRIMARY_TYPES: ComponentType[] = ['text', 'upload', 'choice', 'date'];
const OTHER_TYPES = (Object.keys(componentLabel) as ComponentType[]).filter((t) => !PRIMARY_TYPES.includes(t));

/** Formulir OPD: daftar kartu ringkas; klik Ubah untuk membuka pengaturan lengkap dan Lanjutan (Rahasia / Diperiksa). */
export function FormEditor({ form, templates, teams, checkable, taken, readOnly, onChange }: {
    form: FormDef; templates: TemplateDef[]; teams: { code: string; name: string }[]; checkable: boolean;
    /** Kunci isian yang sudah dipakai formulir lain di kotak yang sama. */
    taken: string[]; readOnly: boolean; onChange: (f: FormDef) => void;
}) {
    const [editing, setEditing] = useState<number | null>(null);
    const set = (components: CardComponent[]) => onChange({ ...form, components });
    const add = (t: ComponentType) => {
        let n = 1;
        while ([...taken, ...form.components.map((c) => c.key)].includes(`${t}_${n}`)) n++;
        const nextIdx = form.components.length;
        set([...form.components, {
            key: `${t}_${n}`, type: t, label: componentLabel[t], required: false, options: t === 'choice' || t === 'multi' ? ['Pilihan 1', 'Pilihan 2'] : undefined,
            ...(t === 'table' ? { columns: [{ key: 'nama', label: 'Nama', type: 'text' as const }, { key: 'keterangan', label: 'Keterangan', type: 'text' as const }] } : {}),
        }]);
        setEditing(nextIdx);
    };
    const codes = Object.fromEntries(teams.map((t) => [t.name, t.code]));
    const names = Object.fromEntries(teams.map((t) => [t.code, t.name]));

    return (
        <fieldset disabled={readOnly} className="min-w-0 space-y-2">
            <Field label="Judul formulir"><Input value={form.title ?? ''} placeholder="Judul yang dibaca OPD" onChange={(e) => onChange({ ...form, title: e.target.value })} /></Field>
            {form.components.map((c, k) => {
                const isOpen = editing === k;
                if (!isOpen) {
                    return (
                        <div key={c.key || k} className="flex items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium text-slate-900">{c.label || '(Tanpa label)'}</p>
                                <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                    <span>{componentLabel[c.type] ?? c.type}</span>
                                    {c.required && <Badge tone="slate">Wajib</Badge>}
                                    {c.verify && checkable && <Badge tone="amber">Diperiksa</Badge>}
                                    {c.secret && <Badge tone="red">Rahasia</Badge>}
                                </div>
                            </div>
                            {!readOnly && (
                                <div className="flex shrink-0 items-center gap-1">
                                    <button type="button" onClick={() => setEditing(k)} aria-label={`Ubah ${c.label}`} className="rounded-md p-1 text-slate-500 hover:bg-white hover:text-brand-700"><Pencil className="size-3.5" /></button>
                                    <button type="button" onClick={() => set(form.components.filter((_, n) => n !== k))} aria-label={`Hapus ${c.label}`} className="rounded-md p-1 text-slate-400 hover:bg-white hover:text-rose-600"><Trash2 className="size-3.5" /></button>
                                </div>
                            )}
                        </div>
                    );
                }
                return (
                    <div key={c.key || k} className="space-y-1">
                        <div className="flex justify-end">
                            <button type="button" onClick={() => setEditing(null)} className="flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline">
                                <ChevronUp className="size-3.5" /> Selesai ubah
                            </button>
                        </div>
                        <ComponentRow c={c} templates={templates} siblings={form.components}
                            onChange={(patch) => set(patchAt(form.components, k, patch))}
                            onMove={(d) => { set(move(form.components, k, d)); setEditing(k + d); }}
                            onRemove={() => { set(form.components.filter((_, n) => n !== k)); setEditing(null); }}
                            extra={(
                                <details className="mt-2" open={!!c.secret || !!c.verify}>
                                    <summary className="cursor-pointer text-xs font-medium text-brand-700">Lanjutan</summary>
                                    <div className="mt-2 space-y-2 rounded-lg bg-white p-2.5 ring-1 ring-slate-200">
                                        {checkable && (
                                            <label className="flex items-center gap-2 text-xs text-slate-700">
                                                <input type="checkbox" className="accent-brand-800" checked={!!c.verify} onChange={(e) => set(patchAt(form.components, k, { verify: e.target.checked }))} />
                                                <ShieldCheck className="size-3.5 text-amber-600" /> Diperiksa Tim Verifikasi
                                            </label>
                                        )}
                                        {['text', 'note', 'url'].includes(c.type) ? (
                                            <label className="flex items-center gap-2 text-xs text-slate-700">
                                                <input type="checkbox" className="accent-brand-800" checked={!!c.secret} onChange={(e) => set(patchAt(form.components, k, { secret: e.target.checked, recipients: [] }))} />
                                                <Lock className="size-3.5 text-slate-500" /> Rahasia
                                            </label>
                                        ) : <p className="text-xs text-slate-500">Rahasia hanya untuk isian teks atau tautan.</p>}
                                        {c.secret && (
                                            <>
                                                <p className="text-xs font-medium text-slate-600">Tim yang boleh membaca</p>
                                                {teams.length ? (
                                                    <CheckGroup label="Tim pembaca" value={(c.recipients ?? []).map((x) => names[x] ?? x)} options={teams.map((t) => t.name)}
                                                        onChange={(v) => set(patchAt(form.components, k, { recipients: v.map((n) => codes[n]) }))} />
                                                ) : <p className="text-xs text-amber-700">Pasang kotak tim di alur dulu agar bisa dipilih di sini.</p>}
                                            </>
                                        )}
                                    </div>
                                </details>
                            )} />
                    </div>
                );
            })}
            {!readOnly && (
                <Select aria-label="Tambah isian" value="" onChange={(e) => e.target.value && add(e.target.value as ComponentType)}>
                    <option value="">+ Tambah isian…</option>
                    <optgroup label="Paling sering dipakai">
                        {PRIMARY_TYPES.map((t) => <option key={t} value={t}>{componentLabel[t]}</option>)}
                    </optgroup>
                    <optgroup label="Lainnya">
                        {OTHER_TYPES.map((t) => <option key={t} value={t}>{componentLabel[t]}</option>)}
                    </optgroup>
                </Select>
            )}
            {!form.components.length && <p className="flex items-center gap-1.5 text-xs text-slate-500"><Plus className="size-3.5" /> Belum ada isian.</p>}
        </fieldset>
    );
}
