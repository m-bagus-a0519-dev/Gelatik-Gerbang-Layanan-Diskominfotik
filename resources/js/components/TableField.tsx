import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/form';
import { formatDate } from '@/lib/utils';
import type { CardComponent } from '@/types';

type Row = Record<string, string>;

/** Tabel isian berulang (F-5) untuk OPD: satu baris per entri (mis. daftar server atau akun), tambah dan hapus baris. */
export function TableInput({ c, value, onValue }: { c: CardComponent; value: unknown; onValue: (v: Row[]) => void }) {
    const cols = c.columns ?? [];
    const rows: Row[] = Array.isArray(value) && value.length ? (value as Row[]) : [{}];
    const max = c.max_rows ?? 50;
    const set = (i: number, k: string, v: string) => onValue(rows.map((r, n) => (n === i ? { ...r, [k]: v } : r)));
    return (
        <div className="space-y-2">
            <div className="overflow-x-auto rounded-lg ring-1 ring-slate-200">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs text-slate-500">
                        <tr>{cols.map((col) => <th key={col.key} className="px-2 py-1.5 font-medium">{col.label}</th>)}<th className="w-10" /></tr>
                    </thead>
                    <tbody>
                        {rows.map((r, i) => (
                            <tr key={i} className="border-t border-slate-100">
                                {cols.map((col) => (
                                    <td key={col.key} className="p-1">
                                        <Input type={col.type === 'number' ? 'number' : col.type === 'date' ? 'date' : 'text'} aria-label={`${col.label} baris ${i + 1}`}
                                            value={r[col.key] ?? ''} onChange={(e) => set(i, col.key, e.target.value)} />
                                    </td>
                                ))}
                                <td className="p-1 text-center">
                                    <Button type="button" variant="ghost" size="icon" aria-label={`Hapus baris ${i + 1}`} onClick={() => onValue(rows.filter((_, n) => n !== i))}><Trash2 /></Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {rows.length < max && <Button type="button" variant="ghost" size="sm" onClick={() => onValue([...rows, {}])}><Plus /> Tambah baris</Button>}
        </div>
    );
}

/** Tampilan tabel isian yang sudah dikirim. */
export function TableValue({ c, rows }: { c: CardComponent; rows: Row[] }) {
    const cols = c.columns ?? [];
    return (
        <div className="overflow-x-auto rounded-lg ring-1 ring-slate-200">
            <table className="w-full text-sm">
                <thead className="bg-slate-50 text-left text-xs text-slate-500"><tr>{cols.map((col) => <th key={col.key} className="px-2 py-1 font-medium">{col.label}</th>)}</tr></thead>
                <tbody>
                    {rows.map((r, i) => (
                        <tr key={i} className="border-t border-slate-100">
                            {cols.map((col) => <td key={col.key} className="px-2 py-1">{col.type === 'date' && r[col.key] ? formatDate(`${r[col.key]}T00:00:00`) : r[col.key] ?? '—'}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
