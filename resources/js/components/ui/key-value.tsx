import type { ReactNode } from 'react';

/** Daftar label–nilai rata kanan (ringkasan permohonan, tinjauan sebelum kirim). */
export function KeyValueList({ items }: { items: [ReactNode, ReactNode][] }) {
    return (
        <dl className="space-y-3 text-sm">
            {items.map(([k, v], i) => (
                <div key={i} className="flex justify-between gap-4">
                    <dt className="text-slate-500">{k}</dt>
                    <dd className="text-right font-medium text-slate-800">{v}</dd>
                </div>
            ))}
        </dl>
    );
}
