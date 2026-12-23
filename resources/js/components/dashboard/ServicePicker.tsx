import { Link } from '@inertiajs/react';
import { ChevronRight, LayoutGrid } from 'lucide-react';

/**
 * Kartu biru di beranda OPD: layanan dikelompokkan menurut kategorinya (dari data layanan, bukan daftar tetap),
 * dan setiap nama layanan membuka formulir pengajuannya.
 */

export interface PickerService { id: number; code: string; name: string; category: string }

export function ServicePicker({ opd, services }: { opd: string; services: PickerService[] }) {
    return (
        <section className="overflow-hidden rounded-3xl bg-gradient-to-br from-brand-800 via-brand-900 to-brand-950 p-6 text-white shadow-soft sm:p-8">
            <p className="text-sm text-brand-200">Selamat datang, {opd}</p>
            <h2 className="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Layanan apa yang Anda butuhkan?</h2>
            <p className="mt-2 text-[15px] text-brand-200">Pilih layanan di bawah untuk mulai mengajukan.</p>

            <div className="mt-6 grid gap-4 md:grid-cols-2">
                {groupByCategory(services).map(([category, list]) => (
                    <div key={category} className="rounded-2xl bg-white/[0.07] p-5 ring-1 ring-white/10">
                        <h3 className="flex items-center gap-2 border-b border-white/10 pb-3 text-xs font-semibold uppercase tracking-wider text-gold-300">
                            <LayoutGrid className="size-4" /> {category}
                        </h3>
                        <ul className="divide-y divide-white/10">
                            {list.map((s) => (
                                <li key={s.id}>
                                    <Link href={`/layanan/${s.code}/ajukan`} className="group flex items-center justify-between gap-3 py-3 text-[15px] font-medium text-white transition hover:text-gold-300">
                                        {s.name}
                                        <ChevronRight className="size-4 shrink-0 text-brand-300 transition group-hover:translate-x-0.5 group-hover:text-gold-300" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </section>
    );
}

/** Kelompok kategori dalam urutan kemunculan pertama. Layanan tanpa kategori masuk "Lainnya". */
function groupByCategory(services: PickerService[]): [string, PickerService[]][] {
    const groups = new Map<string, PickerService[]>();
    services.forEach((s) => {
        const key = s.category || 'Lainnya';
        groups.set(key, [...(groups.get(key) ?? []), s]);
    });

    return [...groups.entries()];
}
