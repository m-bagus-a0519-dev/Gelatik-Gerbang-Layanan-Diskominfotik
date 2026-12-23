import { cva, type VariantProps } from 'class-variance-authority';
import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/** Tombol dasar dengan varian (primary, secondary, ghost, soft, accent, danger) dan ukuran. Di HP semua ukuran minimal 44px (docs/14 §6). */

const button = cva(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                primary: 'bg-brand-900 text-white hover:bg-brand-800 shadow-soft',
                accent: 'bg-gold-400 text-brand-950 hover:bg-gold-300 shadow-soft',
                secondary: 'bg-white text-slate-700 ring-1 ring-inset ring-slate-200 hover:bg-slate-50 hover:text-slate-900 shadow-soft',
                ghost: 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                danger: 'bg-rose-600 text-white hover:bg-rose-700 shadow-soft',
                soft: 'bg-brand-50 text-brand-800 hover:bg-brand-100',
            },
            size: { sm: 'h-8 px-3 text-xs max-md:h-11', md: 'h-9 px-4 max-md:h-11', lg: 'h-11 px-5 text-[15px]', icon: 'size-9 max-md:size-11' },
        },
        defaultVariants: { variant: 'primary', size: 'md' },
    },
);

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof button> {}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(({ className, variant, size, type = 'button', ...props }, ref) => (
    <button ref={ref} type={type} className={cn(button({ variant, size }), className)} {...props} />
));
Button.displayName = 'Button';
export { button as buttonClass };
