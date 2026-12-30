import { ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button, type ButtonProps } from './button';

export interface MenuItem { label: ReactNode; hint?: string; icon?: ReactNode; onSelect: () => void; danger?: boolean }

/** Tombol dengan daftar pilihan (menu tarik-turun ringan). Menu tertutup saat memilih, klik di luar, atau Escape. */
export function MenuButton({ label, icon, items, variant = 'secondary', size = 'sm' }: { label: ReactNode; icon?: ReactNode; items: MenuItem[]; variant?: ButtonProps['variant']; size?: ButtonProps['size'] }) {
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (!open) return;
        const off = (e: MouseEvent | KeyboardEvent) => {
            if (e instanceof KeyboardEvent ? e.key === 'Escape' : !ref.current?.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('mousedown', off);
        document.addEventListener('keydown', off);
        return () => { document.removeEventListener('mousedown', off); document.removeEventListener('keydown', off); };
    }, [open]);
    if (!items.length) return null;
    return (
        <div ref={ref} className="relative">
            <Button size={size} variant={variant} aria-haspopup="menu" aria-expanded={open} onClick={() => setOpen(!open)}>{icon}{label}<ChevronDown className="size-3.5" /></Button>
            {open && (
                <div role="menu" className="absolute left-0 z-30 mt-1 w-72 overflow-hidden rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                    {items.map((it, i) => (
                        <button key={i} role="menuitem" onClick={() => { setOpen(false); it.onSelect(); }}
                            className={`flex w-full items-start gap-2.5 px-3 py-2 text-left text-sm hover:bg-slate-50 ${it.danger ? 'text-rose-700' : 'text-slate-800'}`}>
                            {it.icon && <span className="mt-0.5 shrink-0 [&_svg]:size-4">{it.icon}</span>}
                            <span><span className="block font-medium">{it.label}</span>{it.hint && <span className="block text-xs text-slate-500">{it.hint}</span>}</span>
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
