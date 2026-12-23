import { Bot } from 'lucide-react';
import { buttonClass } from '@/components/ui/button';

/** Tombol slot modul Ai di toolbar penyusun layanan dan halaman indeks penyusun. */
export default function GuideButton({ href, label = 'Panduan AI', title }: { href: string; label?: string; title?: string }) {
    return (
        <a href={href} title={title} className={buttonClass({ variant: 'secondary' })}>
            <Bot className="size-4" /> {label}
        </a>
    );
}
