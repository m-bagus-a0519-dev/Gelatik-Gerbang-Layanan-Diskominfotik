import * as S from '@radix-ui/react-switch';
import { cn } from '@/lib/utils';

/** Sakelar hidup/mati (Radix). */

export function Switch({ checked, onCheckedChange, disabled, label }: { checked: boolean; onCheckedChange: (v: boolean) => void; disabled?: boolean; label?: string }) {
    return (
        <S.Root
            checked={checked}
            onCheckedChange={onCheckedChange}
            disabled={disabled}
            aria-label={label}
            className={cn('relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-brand-400 disabled:opacity-50', checked ? 'bg-brand-800' : 'bg-slate-300')}
        >
            <S.Thumb className={cn('block size-4 rounded-full bg-white shadow transition-transform', checked ? 'translate-x-4.5' : 'translate-x-0.5')} />
        </S.Root>
    );
}
