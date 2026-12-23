import { AlertTriangle, Database, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input, Select } from '@/components/ui/form';

import { uniqueKey, type AvailableOutput, type NeedDef, type NeedSource, type UsageRow } from './types';

/**
 * Kolom kiri editor tugas tim: "Data yang dibutuhkan" (opsional).
 * Mendukung 3 cara tambah (docs/09 poin 8a): pilih hasil kerja tim lain, ketik kebutuhan baru dari OPD,
 * atau tambahkan "Pilihan dari katalog" (pengganti Item paket lama).
 */
export function NeedsPanel({ needs, available, usage, catalogSources = {}, onChange, readOnly }: {
    needs: NeedDef[]; available: AvailableOutput[]; usage: UsageRow[]; catalogSources?: Record<string, string>;
    onChange: (n: NeedDef[]) => void; readOnly: boolean;
}) {
    const [typed, setTyped] = useState('');
    const [addingCatalog, setAddingCatalog] = useState(false);
    const [catLabel, setCatLabel] = useState('');
    const [catSource, setCatSource] = useState(Object.keys(catalogSources)[0] ?? 'data_api');
    const free = available.filter((a) => !needs.some((n) => n.from === a.ref));
    const add = (n: Omit<NeedDef, 'key'>) => onChange([...needs, { key: uniqueKey(needs.map((x) => x.key), n.label), ...n }]);

    const addCatalog = () => {
        if (!catLabel.trim()) return;
        add({ label: catLabel.trim(), kind: 'catalog', catalog_source: catSource, when: 'submission' });
        setCatLabel('');
        setAddingCatalog(false);
    };

    return (
        <section className="space-y-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
            <h3 className="text-sm font-semibold text-slate-800">Data yang dibutuhkan <span className="text-xs font-normal text-slate-500">(opsional)</span></h3>
            {needs.length === 0 && <p className="text-xs text-slate-500">Belum ada. Tulis apa yang dibutuhkan tim untuk mengerjakan tugas ini.</p>}
            <ul className="space-y-1.5">
                {needs.map((n, i) => (
                    <li key={n.key} className="rounded-lg bg-white p-2.5 ring-1 ring-slate-200">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <span className="text-sm text-slate-900">{n.label}</span>
                                <div className="mt-1 flex flex-wrap gap-1">
                                    {n.kind === 'catalog' && (
                                        <Badge tone="sky">Katalog: {catalogSources[n.catalog_source ?? 'data_api'] ?? n.catalog_source ?? 'Inventaris'}</Badge>
                                    )}
                                    {n.when === 'submission' && <Badge tone="slate">Saat pengajuan</Badge>}
                                    {n.when === 'stage_start' && <Badge tone="amber">Saat tim mulai</Badge>}
                                </div>
                            </div>
                            {!readOnly && <button type="button" onClick={() => onChange(needs.filter((_, x) => x !== i))} aria-label={`Hapus kebutuhan ${n.label}`} className="text-slate-400 hover:text-rose-600"><Trash2 className="size-3.5" /></button>}
                        </div>
                        {n.kind === 'catalog' ? (
                            <p className="mt-1 text-[11px] text-slate-500">OPD memilih dari katalog; tim dapat memutuskan per butir.</p>
                        ) : usage.length === 0 ? (
                            <p className="mt-0.5 text-[11px] text-slate-500">Sumber ditentukan saat tugas dipakai di layanan.</p>
                        ) : (
                            usage.map((u) => <SourceLine key={`${u.service}-${u.stage}`} u={u} s={u.sources[n.key]} />)
                        )}
                    </li>
                ))}
            </ul>
            {!readOnly && (
                <div className="space-y-2 border-t border-slate-200 pt-3">
                    {free.length > 0 && (
                        <Select aria-label="Pilih hasil kerja tim lain" value="" onChange={(e) => { const a = free.find((x) => x.ref === e.target.value); if (a) add({ label: a.label, from: a.ref }); }}>
                            <option value="">+ Pilih hasil kerja yang sudah ada…</option>
                            {free.map((a) => <option key={a.ref} value={a.ref}>{a.label} ({a.team})</option>)}
                        </Select>
                    )}
                    <div className="flex gap-2">
                        <Input value={typed} placeholder="atau ketik kebutuhan baru" onChange={(e) => setTyped(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter' && typed.trim()) { add({ label: typed.trim(), kind: 'data' }); setTyped(''); } }} />
                        <Button variant="secondary" size="icon" aria-label="Tambah kebutuhan" disabled={!typed.trim()} onClick={() => { add({ label: typed.trim(), kind: 'data' }); setTyped(''); }}><Plus /></Button>
                    </div>
                    {Object.keys(catalogSources).length > 0 && (
                        addingCatalog ? (
                            <div className="space-y-2 rounded-lg bg-white p-2.5 ring-1 ring-brand-200">
                                <p className="text-xs font-semibold text-slate-700">Pilihan dari katalog (multi-pilih)</p>
                                <Input value={catLabel} placeholder="Mis. Data/API yang dibutuhkan" onChange={(e) => setCatLabel(e.target.value)} />
                                <Select aria-label="Sumber katalog" value={catSource} onChange={(e) => setCatSource(e.target.value)}>
                                    {Object.entries(catalogSources).map(([k, lbl]) => <option key={k} value={k}>{lbl}</option>)}
                                </Select>
                                <div className="flex justify-end gap-1.5">
                                    <Button size="sm" variant="ghost" onClick={() => setAddingCatalog(false)}>Batal</Button>
                                    <Button size="sm" onClick={addCatalog} disabled={!catLabel.trim()}>Tambahkan</Button>
                                </div>
                            </div>
                        ) : (
                            <Button size="sm" variant="ghost" className="w-full justify-start text-brand-700" onClick={() => setAddingCatalog(true)}>
                                <Database className="size-3.5" /> + Pilihan dari katalog Inventaris
                            </Button>
                        )
                    )}
                    <p className="text-[11px] text-slate-500">Kebutuhan baru dianggap ditanyakan ke OPD; pilihan katalog memungkinkan keputusan per butir.</p>
                </div>
            )}
        </section>
    );
}

function SourceLine({ u, s }: { u: UsageRow; s?: NeedSource }) {
    if (!s) return null;
    if (s.kind === 'hilang') {
        return <p className="mt-0.5 flex items-center gap-1 text-[11px] font-medium text-rose-700"><AlertTriangle className="size-3" /> {u.service}: belum ada tim penghasilnya sebelum langkah ini</p>;
    }
    return <p className="mt-0.5 text-[11px] text-slate-500">{u.service}: {s.kind === 'tim' ? `dari ${s.team}` : 'ditanyakan ke OPD'}</p>;
}
