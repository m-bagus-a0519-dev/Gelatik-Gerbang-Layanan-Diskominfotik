import type { CardDef } from '@/components/package/types';
import { afterOf, flowFeature, konsKey, needsVerification, verKey, type PackageInfo, type TeamInfo } from '@/lib/flow';
import { covers, fieldsUpTo } from '@/lib/service-cards';
import { isDisplay, type CardComponent, type Definition, type PhaseDef, type StageDef } from '@/types';

/**
 * Uji jalan di penyusun (Fitur baris 31): untuk satu kotak di diagram, apa yang tampil ke OPD dan ke tim internal
 * (formulir, tombol, pemberitahuan). Dihitung dari definisi dan tugas tim di peramban saja; tidak membuat
 * permohonan dan tidak mengirim notifikasi. Aturannya mengikuti mesin alur. Nama tombol sama dengan `StageActions`.
 */

export type Viewpoint = 'opd' | 'internal';
export interface PointCard { card: CardDef; team: { name: string; color: string }; note?: string }
export interface PointView {
    title: string; who: string; summary: string;
    cards: PointCard[]; items: string[]; actions: string[]; inputs: string[]; outputs: string[]; notify: string[];
}

const SERVICE = { name: 'Isian layanan', color: 'violet' };
const VER_TEAM = 'Tim Verifikasi';

/** Formulir ini meminta surat permohonan? Dikenali dari data baku atau nama pertanyaannya. */
const asksLetter = (cards: PointCard[]) => cards.some((c) => c.card.components.some((x) => x.type === 'upload' && (x.field === 'surat_permohonan' || /surat (permohonan|permintaan|pengantar)/i.test(x.label))));
const formCard = (c: { title: string; description?: string | null; components: CardComponent[] }): PointCard =>
    ({ card: { title: c.title, description: c.description, kind: 'request', show_when: 'submission', components: c.components }, team: SERVICE });

export function pointFor(def: Definition, teams: TeamInfo[], nodeId: string, view: Viewpoint): PointView | null {
    const pkgs: Record<string, PackageInfo> = Object.fromEntries(teams.flatMap((t) => t.packages.map((p) => [p.code, p])));
    const teamOf = (code: string) => teams.find((t) => t.code === code);
    const ph = def.phases.find((p) => nodeId.startsWith(`${p.key}.`) || p.stages.some((s) => s.key === nodeId) || (p.gap_stages ?? []).some((s) => s.key === nodeId));
    if (!ph) return null;
    const pi = def.phases.indexOf(ph);
    const fields = fieldsUpTo(def, ph.key);
    const empty: PointView = { title: '', who: '', summary: '', cards: [], items: [], actions: [], inputs: [], outputs: [], notify: [] };
    const itemNames = (p: PhaseDef) => (p.items === undefined ? (pi === 0 ? def.phases.flatMap((x) => x.stages) : []).flatMap((s) => pkgs[s.package]?.item_list ?? []).map((i) => i.name)
        : Object.values(pkgs).flatMap((pk) => pk.item_list).filter((i) => p.items!.includes(i.id)).map((i) => i.name));
    const pkgCards = (st: StageDef, when: string[]): PointCard[] => (pkgs[st.package]?.cards ?? []).filter((c) => when.includes(c.show_when) && !(st.asked_up_front && c.show_when === 'stage_start' && c.kind === 'request'))
        .map((c) => ({ card: { ...c, kind: c.kind as CardDef['kind'] }, team: { name: teamOf(st.team)?.name ?? st.team, color: teamOf(st.team)?.color ?? 'slate' },
            note: c.show_when !== 'complete' && covers(fields, c.components) ? 'Tidak muncul: jawaban wajibnya sudah diisi di formulir pengajuan' : undefined }));

    if (nodeId === `${ph.key}.entry`) {
        const first = pi === 0;
        const opening = ph.opened_by === 'opd';
        const cards = ph.opened_by === 'auto' ? [] : [...(ph.service_cards ?? []).map(formCard), ...(first ? ph.stages.flatMap((s) => pkgCards(s, ['submission'])) : [])];
        const items = ph.opened_by === 'auto' ? [] : itemNames(ph);
        const titled = (ph.service_cards ?? []).some((c) => c.components.some((x) => x.as_title && x.type === 'text' && x.required && !x.secret && !x.show_if?.key));
        const heading = ph.opening_card?.title || 'Lanjutkan permohonan';
        const fill = [cards.length ? `formulir${asksLetter(cards) ? ' (termasuk surat permohonan)' : ''}` : '', items.length ? 'pilihan kebutuhan' : ''].filter(Boolean).join(' dan ');
        return { ...empty,
            title: first ? 'OPD mengajukan' : opening ? `OPD melanjutkan: ${heading}` : 'Bagian ini berjalan sendiri',
            who: 'OPD',
            summary: first ? `OPD ${[titled ? '' : 'menulis judul permohonan', fill && `mengisi ${fill}`].filter(Boolean).join(', ')}, lalu meninjau dan mengirim.`
                : opening ? `OPD ${fill ? `mengisi ${fill}, lalu ` : ''}menekan "Lanjutkan permohonan". ${flowFeature('pengingat_titik_tunggu') ? `Diingatkan tiap ${ph.wait?.remind_days ?? 14} hari, batasnya ${ph.wait?.deadline_days ?? 90} hari. ` : ''}Tim Verifikasi bisa menutup permohonan bila OPD tidak melanjutkan.`
                    : 'Tidak ada yang perlu dilakukan OPD. Bagian ini mulai begitu bagian sebelumnya selesai.',
            cards: view === 'opd' ? cards : [],
            items,
            notify: first ? [needsVerification(def, ph) ? `${VER_TEAM}: berkas masuk` : 'Tim pertama: tugas baru siap'] : opening ? ['OPD: bisa melanjutkan permohonan (saat bagian sebelumnya selesai)'] : [] };
    }
    if (nodeId === verKey(ph.key)) {
        const need = needsVerification(def, ph);
        const checked = (ph.service_cards ?? []).flatMap((c) => c.components.filter((x) => x.verify).map((x) => `${x.label}${x.verify_hint ? `: ${x.verify_hint}` : ''}`));
        const optional = ph.stages.filter((s) => s.optional).map((s) => `${s.name}${s.optional_field && flowFeature('opsional_ikut_isian') ? ' (mengikuti jawaban OPD)' : ''}`);
        return { ...empty, title: 'Pemeriksaan berkas', who: VER_TEAM,
            summary: need ? `${checked.length ? 'Tim Verifikasi memeriksa jawaban OPD yang dicentang "diperiksa" di kotak Tim Verifikasi.' : 'Tim Verifikasi membaca seluruh pengajuan. Belum ada jawaban yang dicentang untuk diperiksa di kotak Tim Verifikasi.'}${ph.verify_always ? ' Tim teknis bekerja bersamaan karena layanan darurat.' : ''}${optional.length ? ' Tim Verifikasi juga memilih langkah opsional yang dijalankan.' : ''}`
                : def.verification_mode === 'auto' ? 'Diloloskan otomatis (layanan darurat).' : 'Dilewati, karena tidak ada jawaban yang perlu diperiksa.',
            inputs: view === 'internal' && need ? checked.map((x) => `Periksa ${x}`) : [],
            actions: view === 'internal' && need ? [`Berkas lengkap${optional.length ? `, sambil memilih langkah opsional: ${optional.join(', ')}` : ''}`, 'Kembalikan berkas ke OPD untuk diperbaiki', 'Tolak permohonan'] : [],
            notify: need ? ['OPD: berkas lengkap, atau berkas perlu diperbaiki', 'Tim berikutnya: tugas baru siap'] : [] };
    }
    if (nodeId === konsKey(ph.key)) {
        const official = ph.stages.flatMap((s) => (pkgs[s.package]?.outputs ?? []).filter((o) => o.official).map((o) => `${o.label} (${s.name})`));
        const team = ph.closing === 'team';
        const next = def.phases[pi + 1];
        return { ...empty, title: team ? 'Selesai, ditutup tim' : `Kirim hasil: ${ph.result_label || 'Hasil akhir'}`, who: team ? 'Tim terakhir' : VER_TEAM,
            summary: team ? 'Bagian ini selesai begitu semua tim selesai. Pesan tim untuk OPD menjadi isi hasilnya.' : 'Tim Verifikasi memeriksa hasil tim, lalu mengirim hasil akhir ke OPD. Lampiran resmi dari tim ikut otomatis.',
            actions: view === 'internal' && !team ? [official.length ? 'Kirim hasil akhir (lampiran resmi dari tim ikut; dokumen tambahan opsional)' : 'Kirim hasil akhir (berkas atau tautan)', 'Kembalikan ke tim bila hasilnya belum sesuai'] : [],
            outputs: official,
            notify: ['OPD: hasil terbit', next ? (next.opened_by === 'opd' ? 'OPD: bisa melanjutkan ke bagian berikutnya' : 'Bagian berikutnya mulai otomatis') : 'OPD: permohonan selesai'] };
    }
    const st = [...ph.stages, ...(ph.gap_stages ?? [])].find((s) => s.key === nodeId);
    if (!st) return null;
    if (st.type === 'opd') {
        return { ...empty, title: st.name, who: 'OPD',
            summary: 'OPD diminta mengisi formulir ini di tengah jalan. Langkah sesudahnya menunggu, langkah lain tetap berjalan.',
            cards: view === 'opd' && st.form ? [formCard(st.form)] : [],
            notify: ['OPD: ada formulir yang perlu diisi', 'Tim berikutnya: tugas baru siap (setelah OPD mengirim)'] };
    }
    const pkg = pkgs[st.package];
    const team = teamOf(st.team);
    // Cermin ServiceCards::inputsFor: semua tim membaca, kecuali jawaban rahasia (atau sakelar penerima) yang dibatasi tim tertentu.
    const reads = (x: CardComponent) => !(flowFeature('penerima_isian') || (x.secret && x.recipients?.length)) || (x.recipients ?? []).includes(st.team)
        || (!!x.field && (pkg?.cards ?? []).some((c) => c.components.some((y) => y.field === x.field)));
    // Formulir Kotak OPD di tengah ikut terbaca bila sudah diisi: yang ada di bagian sebelumnya atau di jalur sebelum langkah ini.
    const before = new Set<string>();
    const todo = [...afterOf(st)]; // salinan: pop() di bawah tidak boleh mengubah alurnya
    for (let k = todo.pop(); k; k = todo.pop()) {
        const prev = ph.stages.find((s) => s.key === k);
        if (prev && !before.has(k)) { before.add(k); todo.push(...afterOf(prev)); }
    }
    const midForms = def.phases.slice(0, pi + 1).flatMap((p) => p.stages.filter((s) => s.type === 'opd' && (p !== ph || before.has(s.key)))).flatMap((s) => s.form?.components ?? []);
    const fromOpd = [...def.phases.slice(0, pi + 1).flatMap((p) => p.service_cards ?? []).flatMap((c) => c.components), ...midForms]
        .filter((x) => !isDisplay(x) && reads(x))
        .map((x) => `${x.label}${x.secret ? ' (rahasia)' : ''}`);
    return { ...empty, title: st.name, who: team?.name ?? st.team,
        summary: `${st.optional ? 'Langkah opsional. ' : ''}${(ph.gap_stages ?? []).includes(st) ? 'Berjalan selagi menunggu OPD melanjutkan. ' : ''}Tugas tim: ${pkg?.name ?? 'belum dipilih'}.`,
        cards: view === 'opd' ? pkgCards(st, ['stage_start', 'complete']) : [],
        inputs: view === 'internal' ? [...fromOpd.map((x) => `Dari OPD: ${x}`), ...(pkg?.inputs ?? []).map((r) => `Dari tim lain: ${r}`)] : [],
        outputs: (pkg?.outputs ?? []).map((o) => `${o.label}${o.required ? ' (wajib)' : ''}${o.official ? ', lampiran resmi' : ''}`),
        actions: view === 'internal' ? ['Mulai kerjakan', 'Selesaikan langkah', 'Kembalikan ke tim sebelumnya atau ke OPD', 'Minta tindakan OPD: kirim pesan atau formulir', 'Alihkan ke anggota lain'] : [],
        notify: [`${team?.name ?? st.team}: tugas baru siap`, ...((pkg?.cards ?? []).some((c) => c.show_when === 'complete') ? ['OPD: informasi dari tim saat langkah selesai'] : [])] };
}
