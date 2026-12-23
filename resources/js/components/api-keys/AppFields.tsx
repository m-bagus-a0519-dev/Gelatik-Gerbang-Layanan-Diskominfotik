import { Checkbox, Field, Input } from '@/components/ui/form';
import type { PackageOption } from './types';

/** Isian khusus kunci aplikasi: paket fitur dan versi minimum (docs/22 §2–3). */
export function AppFields({ packages, value, version, errors, onPackages, onVersion }: {
    packages: PackageOption[]; value: string[]; version: string; errors: Record<string, string>; onPackages: (v: string[]) => void; onVersion: (v: string) => void;
}) {
    const toggle = (key: string, on: boolean) => onPackages(key === 'penuh' ? (on ? ['penuh'] : []) : on ? [...value.filter((v) => v !== 'penuh'), key] : value.filter((v) => v !== key));
    return (
        <>
            <div>
                <p className="mb-1 text-sm font-medium text-slate-700">Paket fitur</p>
                <p className="mb-3 text-xs text-slate-500">Batas untuk aplikasinya. Hak tiap orang tetap mengikuti akunnya, dan kunci ini saja tidak membuka data apa pun.</p>
                <div className="space-y-3">
                    {packages.map((p) => <Checkbox key={p.key} label={p.label} description={p.description} checked={value.includes(p.key)} onChange={(on) => toggle(p.key, on)} />)}
                </div>
                {errors.packages && <p className="mt-2 text-xs font-medium text-rose-600">{errors.packages}</p>}
            </div>
            <Field label="Versi minimum aplikasi (opsional)" hint="Versi lebih lama diminta memperbarui." error={errors.min_version}><Input value={version} placeholder="1.0.0" onChange={(e) => onVersion(e.target.value)} /></Field>
        </>
    );
}
