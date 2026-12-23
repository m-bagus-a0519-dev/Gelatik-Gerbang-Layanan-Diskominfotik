import { Plus } from 'lucide-react';
import { iconNames, Icon } from '@/components/icons';
import { Button } from '@/components/ui/button';
import { ChoiceGroup } from '@/components/ui/choice-group';
import { Field, Input, Textarea } from '@/components/ui/form';
import { cn } from '@/lib/utils';
import type { Definition } from '@/types';
import { PanelHeader, PanelSection } from './PanelSection';

/** Panel layanan (tanpa pilihan): identitas di katalog OPD, ikon, dan mode verifikasi. */

export interface ServiceMeta { name: string; description?: string | null; category?: string | null; icon?: string | null }

/** Ikon navigasi aplikasi; tidak ditawarkan sebagai ikon layanan. */
const navIcons = ['home', 'inbox', 'user-cog', 'toggle-right', 'scroll-text', 'workflow', 'users', 'package', 'layout-grid', 'image', 'archive', 'key-round'];

const verificationModes: { value: Definition['verification_mode']; label: string; description: string }[] = [
    { value: 'manual', label: 'Wajib diperiksa dulu', description: 'Tim Verifikasi memeriksa berkas sebelum tim lain bekerja.' },
    { value: 'auto', label: 'Diloloskan otomatis', description: 'Untuk layanan darurat. Semua tahap opsional ikut dijalankan.' },
];

export function ServicePanel({ def, meta, readOnly, onChange, onMeta, onAddPhase }: {
    def: Definition; meta: ServiceMeta; readOnly?: boolean; onChange: (d: Definition) => void; onMeta: (m: ServiceMeta) => void; onAddPhase: () => void;
}) {
    return (
        <fieldset disabled={readOnly}>
            <PanelHeader context="Layanan dinas" title={meta.name} />
            <PanelSection title="Tampil di katalog OPD">
                <Field label="Nama layanan"><Input value={meta.name} onChange={(e) => onMeta({ ...meta, name: e.target.value })} /></Field>
                <Field label="Kategori"><Input value={meta.category ?? ''} onChange={(e) => onMeta({ ...meta, category: e.target.value })} /></Field>
                <Field label="Deskripsi"><Textarea rows={3} value={meta.description ?? ''} onChange={(e) => onMeta({ ...meta, description: e.target.value })} /></Field>
                <div>
                    <p className="mb-1.5 text-sm font-medium text-slate-700">Ikon</p>
                    <div className="flex flex-wrap gap-1.5">
                        {iconNames.filter((n) => !navIcons.includes(n)).map((n) => (
                            <button key={n} type="button" onClick={() => onMeta({ ...meta, icon: n })} className={cn('flex size-9 items-center justify-center rounded-lg ring-1 ring-inset', meta.icon === n ? 'bg-brand-900 text-gold-300 ring-brand-900' : 'bg-white text-slate-600 ring-slate-200')} aria-label={n}>
                                <Icon name={n} className="size-4" />
                            </button>
                        ))}
                    </div>
                </div>
            </PanelSection>
            <PanelSection title="Mode verifikasi">
                <ChoiceGroup layout="stack" label="Mode verifikasi" value={def.verification_mode} options={verificationModes}
                    onChange={(v) => onChange({ ...def, verification_mode: v })} />
            </PanelSection>
            {!readOnly && <div className="border-t border-slate-100 px-4 py-3"><Button size="sm" variant="soft" onClick={onAddPhase}><Plus /> Tambah fase</Button></div>}
        </fieldset>
    );
}
