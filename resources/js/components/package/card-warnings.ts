import { isDisplay } from '@/types';
import type { CardDef } from './types';

/**
 * Peringatan kombinasi kartu paket yang tidak masuk akal (temuan F-13). Hanya peringatan di editor; paket tetap bisa
 * disimpan karena ada kebutuhan yang sah di luar aturan umum.
 */
export function cardWarnings(card: CardDef): string[] {
    const inputs = card.components.filter((c) => !isDisplay(c));
    const out: string[] = [];
    if (card.kind === 'info' && inputs.length)
        out.push('Kartu informasi tidak diisi OPD, jadi isiannya tidak terpakai. Ubah jenis menjadi Permintaan atau hapus isiannya.');
    if (card.kind === 'request' && card.show_when === 'complete')
        out.push('Kartu permintaan saat tahap selesai tidak bisa ditunggu jawabannya karena tahapnya sudah selesai. Pakai "Saat tahap dimulai" atau "Dimunculkan manual".');
    if (card.kind === 'request' && !inputs.length)
        out.push('Kartu permintaan tanpa isian: OPD hanya bisa menekan Kirim. Tambahkan isian atau ubah menjadi kartu informasi.');
    if (card.kind === 'info' && card.show_when === 'submission')
        out.push('Kartu informasi saat pengajuan lebih tepat ditulis sebagai teks info di kartu layanan (Penyusun → Kartu layanan).');
    return out;
}
