import { Search } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { Input } from './form';

/** Kotak cari dengan ikon; mengirim nilai saat Enter ditekan. */
export function SearchInput({ initial = '', onSearch, placeholder, className }: { initial?: string; onSearch: (q: string) => void; placeholder: string; className?: string }) {
    const [q, setQ] = useState(initial);
    return (
        <form className={cn('relative flex-1', className)} onSubmit={(e) => { e.preventDefault(); onSearch(q); }}>
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={placeholder} className="pl-9" />
        </form>
    );
}
