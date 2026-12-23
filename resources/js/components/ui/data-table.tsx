import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export interface Column<T> { key: string; header: ReactNode; render: (row: T) => ReactNode; className?: string }

/** Tabel data sederhana: kolom ditentukan lewat render, baris bergaris, bisa digulir mendatar di layar kecil. */
export function DataTable<T>({ columns, rows, rowKey, empty }: { columns: Column<T>[]; rows: T[]; rowKey: (row: T) => string | number; empty?: ReactNode }) {
    if (!rows.length && empty) return <>{empty}</>;
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="text-left text-xs text-slate-500">
                    <tr>{columns.map((c) => <th key={c.key} className={cn('px-5 py-2.5 font-medium', c.className)}>{c.header}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((r) => (
                        <tr key={rowKey(r)} className="hover:bg-slate-50/60">
                            {columns.map((c) => <td key={c.key} className={cn('px-5 py-3', c.className)}>{c.render(r)}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
