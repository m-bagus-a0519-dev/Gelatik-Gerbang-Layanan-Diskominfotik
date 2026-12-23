import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Kartu putih berbingkai dengan kepala (judul, keterangan, aksi) dan badan. */

export function Card({ className, ...p }: HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('rounded-2xl bg-white ring-1 ring-slate-200/80 shadow-soft', className)} {...p} />;
}

export function CardHeader({ title, description, action, className }: { title: ReactNode; description?: ReactNode; action?: ReactNode; className?: string }) {
    return (
        <div className={cn('flex items-start justify-between gap-4 px-5 pt-5 pb-3', className)}>
            <div className="min-w-0">
                <h3 className="text-[15px] font-semibold text-slate-900">{title}</h3>
                {description && <p className="mt-0.5 text-sm text-slate-500">{description}</p>}
            </div>
            {action}
        </div>
    );
}

export function CardBody({ className, ...p }: HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('px-5 pb-5', className)} {...p} />;
}
