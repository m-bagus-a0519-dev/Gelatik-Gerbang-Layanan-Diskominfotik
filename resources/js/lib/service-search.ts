/** Huruf awal yang luluh setelah awalan me-: tanda → menandatangani, sewa → menyewa, kirim → mengirim, pakai → memakai. */
const MELTED: Record<string, string> = { t: 'n', s: 'ny', k: 'ng', p: 'm' };

/**
 * Pencarian layanan di katalog dan halaman depan: setiap kata harus ditemukan, urutannya bebas, termasuk di "kata kunci lain"
 * yang ditulis admin website. Aturan yang sama dipakai asisten di server (App\Support\ServiceSearch).
 */
export function matchesService(query: string, s: { name: string; code: string; category?: string | null; description?: string | null; keywords?: string | null }): boolean {
    const text = [s.name, s.code, s.category, s.description, s.keywords].filter(Boolean).join(' ').toLowerCase();
    return query.toLowerCase().split(/[\s,]+/).every((w) => text.includes(w) || (w.length > 3 && !!MELTED[w[0]] && text.includes(`me${MELTED[w[0]]}${w.slice(1)}`)));
}
