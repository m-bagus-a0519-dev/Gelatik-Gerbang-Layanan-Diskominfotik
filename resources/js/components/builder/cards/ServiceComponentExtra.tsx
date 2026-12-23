import { Lock, ShieldCheck } from 'lucide-react';
import { CheckGroup } from '@/components/ui/check-group';
import { Input } from '@/components/ui/form';
import { flowFeature } from '@/lib/flow';
import type { CardComponent } from '@/types';

/**
 * Pengaturan isian khusus kartu layanan: tim penerima (bisa banyak), diperiksa Tim Verifikasi beserta petunjuknya,
 * dan rahasia (hanya isian teks atau tautan). Tanpa penerima, isian hanya untuk Tim Verifikasi.
 */
export function ServiceComponentExtra({ c, teams, onChange }: {
    c: CardComponent; teams: { code: string; name: string }[]; onChange: (patch: Partial<CardComponent>) => void;
}) {
    const nameOf = Object.fromEntries(teams.map((t) => [t.name, t.code]));
    const codeName = Object.fromEntries(teams.map((t) => [t.code, t.name]));
    const canSecret = ['text', 'note', 'url'].includes(c.type);
    return (
        <div className="mt-2 space-y-2 rounded-lg bg-white p-2.5 ring-1 ring-slate-200">
            {flowFeature('penerima_isian') ? <div>
                <p className="mb-1 text-xs font-medium text-slate-600">Diteruskan ke tim</p>
                {teams.length ? (
                    <CheckGroup label="Penerima" value={(c.recipients ?? []).map((x) => codeName[x] ?? x)} options={teams.map((t) => t.name)}
                        onChange={(names) => onChange({ recipients: names.map((n) => nameOf[n]).filter(Boolean) })} />
                ) : <p className="text-xs text-slate-400">Belum ada tahap tim di alur.</p>}
                {!(c.recipients ?? []).length && <p className="mt-1 text-xs text-slate-500">Tanpa penerima: hanya dibaca Tim Verifikasi.</p>}
            </div> : <p className="text-xs text-slate-500">Terbaca semua tim di alur ini.</p>}
            <label className="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" className="accent-brand-800" checked={!!c.verify} onChange={(e) => onChange({ verify: e.target.checked })} />
                <ShieldCheck className="size-3.5 text-amber-600" /> Diperiksa Tim Verifikasi
            </label>
            {c.verify && (
                <Input value={c.verify_hint ?? ''} placeholder="Petunjuk pemeriksaan (hanya dibaca Tim Verifikasi)"
                    onChange={(e) => onChange({ verify_hint: e.target.value || null })} />
            )}
            {canSecret && (
                <label className="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" className="accent-brand-800" checked={!!c.secret} onChange={(e) => onChange({ secret: e.target.checked })} />
                    <Lock className="size-3.5 text-slate-500" /> Rahasia: hanya tim penerima, disembunyikan setelah tahapnya selesai
                </label>
            )}
        </div>
    );
}
