import type { ReactNode } from 'react';

/** Bagian berjudul di panel kanan penyusun layanan (dipisah garis tipis). */
export function PanelSection({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="space-y-3 border-t border-slate-100 px-4 py-4 first:border-t-0">
            <p className="text-xs font-semibold text-slate-500">{title}</p>
            {children}
        </div>
    );
}

/** Kepala panel: konteks kecil di atas, nama besar di bawah. */
export function PanelHeader({ context, title, children }: { context: ReactNode; title: ReactNode; children?: ReactNode }) {
    return (
        <div className="px-4 pt-4 pb-3">
            <p className="text-xs text-slate-500">{context}</p>
            <p className="truncate font-semibold text-slate-900">{title}</p>
            {children}
        </div>
    );
}
