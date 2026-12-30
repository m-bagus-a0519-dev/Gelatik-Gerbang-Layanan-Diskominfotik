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
        out.push('Formulir informasi tidak diisi OPD, jadi isiannya tidak terpakai. Ubah jenis menjadi Permintaan atau hapus isiannya.');
    if (card.kind === 'request' && card.show_when === 'complete')
        out.push('Formulir permintaan saat langkah selesai tidak bisa ditunggu jawabannya karena langkahnya sudah selesai. Pakai "Dimunculkan manual".');
    if (card.kind === 'request' && card.show_when === 'stage_start')
        out.push('Tidak muncul sendiri di layanan yang disusun sekarang: pertanyaannya ada di formulir OPD susunan admin website. Pakai "Dimunculkan manual" bila tim yang mengirimnya.');
    if (card.kind === 'request' && !inputs.length)
        out.push('Formulir permintaan tanpa isian: OPD hanya bisa menekan Kirim. Tambahkan isian atau ubah menjadi informasi.');
    if (card.kind === 'info' && card.show_when === 'submission')
        out.push('Informasi saat pengajuan lebih tepat ditulis sebagai Teks info di formulir pengajuan (Penyusun layanan).');
    return out;
}
