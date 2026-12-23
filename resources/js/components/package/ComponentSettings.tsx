import { CheckGroup } from '@/components/ui/check-group';
import { Input, Select } from '@/components/ui/form';
import type { CardComponent } from '@/types';
import { useCardOptions } from './card-options';
import { ColumnsEditor } from './ColumnsEditor';
import { OptionsEditor } from './OptionsEditor';
import { ShowIfSetting } from './ShowIfSetting';
import type { TemplateDef } from './types';

/**
 * Pengaturan tambahan satu komponen sesuai jenisnya: pilihan, batas dan satuan angka, template dan batas berkas
 * unggahan, isian otomatis, serta isian baku (nama bersama agar kartu paket tidak meminta isian yang sama dua kali).
 */
export function ComponentSettings({ c, templates, onChange, siblings = [] }: {
    c: CardComponent; templates: TemplateDef[]; onChange: (patch: Partial<CardComponent>) => void; siblings?: CardComponent[];
}) {
    const opts = useCardOptions();
    if (c.type === 'heading' || c.type === 'info') return null;
    const used = !!(c.field || c.prefill || c.show_if || c.accept?.length || c.max_kb);
    return (
        <>
            <TypeSettings c={c} templates={templates} onChange={onChange} />
            {/* Penyederhanaan 15 Des: pengaturan jarang dipakai dilipat; terbuka sendiri bila sudah ada yang diisi. */}
            <details className="mt-2 rounded-lg bg-white/60 px-2.5 py-1.5 ring-1 ring-slate-200" open={used}>
                <summary className="cursor-pointer text-xs font-medium text-slate-500">Pengaturan lanjutan{used ? ' (dipakai)' : ''}</summary>
                {c.type === 'upload' && <UploadLimits c={c} onChange={onChange} />}
                <ShowIfSetting c={c} siblings={siblings} onChange={onChange} />
            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                <Select value={c.field ?? ''} aria-label="Isian baku" onChange={(e) => onChange({ field: e.target.value || null })}>
                    <option value="">Tanpa isian baku</option>
                    {Object.entries(opts.standardFields).map(([k, v]) => <option key={k} value={k}>Isian baku: {v}</option>)}
                </Select>
                {(c.type === 'text' || c.type === 'note') && (
                    <Select value={c.prefill ?? ''} aria-label="Isian otomatis" onChange={(e) => onChange({ prefill: e.target.value || null })}>
                        <option value="">Tanpa isian otomatis</option>
                        {Object.entries(opts.prefillSources).map(([k, v]) => <option key={k} value={k}>Isi otomatis: {v}</option>)}
                    </Select>
                )}
            </div>
            </details>
        </>
    );
}

function TypeSettings({ c, templates, onChange }: { c: CardComponent; templates: TemplateDef[]; onChange: (patch: Partial<CardComponent>) => void }) {
    const opts = useCardOptions();
    if (c.type === 'choice' || c.type === 'multi') {
        return <OptionsEditor options={c.options ?? []} onChange={(options) => onChange({ options })} />;
    }
    if (c.type === 'table') return <ColumnsEditor c={c} onChange={onChange} />;
    if (c.type === 'number') {
        return (
            <div className="mt-2 grid gap-2 sm:grid-cols-3">
                <Input type="number" value={c.min ?? ''} placeholder="Minimum (boleh kosong)" aria-label="Minimum"
                    onChange={(e) => onChange({ min: e.target.value === '' ? null : Number(e.target.value) })} />
                <Input type="number" value={c.max ?? ''} placeholder="Maksimum (boleh kosong)" aria-label="Maksimum"
                    onChange={(e) => onChange({ max: e.target.value === '' ? null : Number(e.target.value) })} />
                <Input value={c.unit ?? ''} placeholder="Satuan, mis. GB" aria-label="Satuan" onChange={(e) => onChange({ unit: e.target.value || null })} />
            </div>
        );
    }
    if (c.type === 'upload' && templates.length > 0) {
        return (
            <Select className="mt-2" value={c.template_id ?? ''} onChange={(e) => onChange({ template_id: e.target.value ? Number(e.target.value) : null })}>
                <option value="">Tanpa template</option>
                {templates.map((t) => <option key={t.id} value={t.id}>Template: {t.name} (v{t.version}){t.own === false && t.team ? ` — milik ${t.team}` : ''}</option>)}
            </Select>
        );
    }
    return null;
}

/** Batas jenis dan ukuran berkas untuk isian unggah (di pengaturan lanjutan). */
function UploadLimits({ c, onChange }: { c: CardComponent; onChange: (patch: Partial<CardComponent>) => void }) {
    const opts = useCardOptions();
    const maxMb = c.max_kb ? Math.round((c.max_kb / 1024) * 10) / 10 : '';
    return (
        <div className="mt-2 space-y-2">
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-xs text-slate-500">Jenis berkas (kosong = semua):</span>
                <CheckGroup label="Jenis berkas" value={c.accept ?? []} options={opts.uploadTypes} onChange={(v) => onChange({ accept: v.length ? v : null })} />
            </div>
            <div className="flex items-center gap-2">
                <Input type="number" min={0.1} step={0.1} className="w-32" value={maxMb} placeholder="Batas MB" aria-label="Batas ukuran (MB)"
                    onChange={(e) => onChange({ max_kb: e.target.value === '' ? null : Math.min(opts.maxUploadKb, Math.round(Number(e.target.value) * 1024)) })} />
                <span className="text-xs text-slate-500">MB, kosong = batas umum portal</span>
            </div>
        </div>
    );
}
