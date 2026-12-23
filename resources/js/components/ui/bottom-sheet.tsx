import * as D from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Lembar bawah di HP (≤768px) yang otomatis tampil sebagai dialog di desktop (docs/14 §1 & §6).
 * Satu komponen untuk desktop dan HP agar tidak ada halaman/dialog ganda.
 */

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    children: ReactNode;
    footer?: ReactNode;
    className?: string;
}

export function BottomSheet({ open, onOpenChange, title, description, children, footer, className }: Props) {
    return (
        <D.Root open={open} onOpenChange={onOpenChange}>
            <D.Portal>
                <D.Overlay className="fixed inset-0 z-50 bg-brand-950/50 backdrop-blur-[2px]" />
                <D.Content
                    className={cn(
                        'fixed inset-x-0 bottom-0 z-50 flex max-h-[88dvh] w-full flex-col rounded-t-3xl bg-white shadow-lift ring-1 ring-slate-200 focus:outline-none',
                        'md:inset-auto md:left-1/2 md:top-1/2 md:max-w-lg md:-translate-x-1/2 md:-translate-y-1/2 md:rounded-2xl',
                        className,
                    )}
                >
                    <div className="mx-auto mt-2.5 h-1.5 w-10 rounded-full bg-slate-200 md:hidden" aria-hidden="true" />
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div className="min-w-0">
                            <D.Title className="text-base font-bold text-ink">{title}</D.Title>
                            {description && <D.Description className="mt-1 text-xs leading-relaxed text-muted">{description}</D.Description>}
                        </div>
                        <D.Close
                            aria-label="Tutup"
                            className="flex size-9 shrink-0 items-center justify-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        >
                            <X className="size-4" />
                        </D.Close>
                    </div>
                    <div className="flex-1 overflow-y-auto px-5 py-4 overscroll-contain-mobile scrollbar-thin">{children}</div>
                    {footer && <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-5 py-3.5 pb-safe md:pb-3.5">{footer}</div>}
                </D.Content>
            </D.Portal>
        </D.Root>
    );
}
