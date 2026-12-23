import { Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/form';

/**
 * Daftar opsi untuk isian "Pilih satu" / "Pilih beberapa" (kartu) dan "Pilihan" (item): satu baris per opsi.
 * Opsi boleh memuat koma. Baris kosong dibuang server saat paket disimpan.
 */
export function OptionsEditor({ options, onChange }: { options: string[]; onChange: (options: string[]) => void }) {
    const list = options.length ? options : [''];
    const set = (i: number, v: string) => onChange(list.map((o, n) => (n === i ? v : o)));

    return (
        <div className="mt-2 space-y-1.5">
            <p className="text-xs font-medium text-slate-500">Opsi (satu per baris)</p>
            {list.map((o, i) => (
                <div key={i} className="flex items-center gap-1.5">
                    <Input value={o} placeholder={`Opsi ${i + 1}`} aria-label={`Opsi ${i + 1}`} onChange={(e) => set(i, e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                onChange([...list.slice(0, i + 1), '', ...list.slice(i + 1)]);
                            }
                        }} />
                    <Button variant="ghost" size="icon" aria-label={`Hapus opsi ${i + 1}`} disabled={list.length === 1}
                        onClick={() => onChange(list.filter((_, n) => n !== i))}><X /></Button>
                </div>
            ))}
            <Button variant="ghost" size="sm" onClick={() => onChange([...list, ''])}><Plus /> Opsi</Button>
        </div>
    );
}
