import type { ReactNode } from 'react';
import { cn, toneClass, toneDot, type Tone } from '@/lib/utils';

/** Label kecil berwarna untuk status dan penanda. */

export function Badge({ tone = 'slate', dot, children, className }: { tone?: Tone; dot?: boolean; children: ReactNode; className?: string }) {
    return (
        <span className={cn('inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset whitespace-nowrap', toneClass[tone], className)}>
            {dot && <span className={cn('size-1.5 rounded-full', toneDot[tone])} />}
            {children}
        </span>
    );
}
