import type { ReactNode } from 'react';
import { Card, CardHeader } from './card';

/** Kartu berjudul berisi daftar baris bergaris (pola paling sering di beranda dan halaman detail). */
export function ListCard({ title, description, action, children, empty, className }: {
    title: ReactNode; description?: ReactNode; action?: ReactNode; children?: ReactNode; empty?: ReactNode; className?: string;
}) {
    const hasRows = Array.isArray(children) ? children.length > 0 : !!children;
    return (
        <Card className={className}>
            <CardHeader title={title} description={description} action={action} />
            {hasRows ? <ul className="divide-y divide-slate-100 border-t border-slate-100">{children}</ul> : empty && <div className="px-5 pb-5">{empty}</div>}
        </Card>
    );
}
