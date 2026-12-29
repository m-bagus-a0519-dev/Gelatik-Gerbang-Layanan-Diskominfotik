import type { CardDef } from '@/components/package/types';
import { flowFeature, konsKey, needsVerification, verKey, type PackageInfo, type TeamInfo } from '@/lib/flow';
import { covers, fieldsUpTo } from '@/lib/service-cards';
import { isDisplay, type Definition, type PhaseDef, type StageDef } from '@/types';

/**
 * Uji jalan di penyusun (Fitur baris 31): untuk satu titik di diagram, apa yang tampil ke OPD dan ke tim internal
 * (kartu dan isian, tombol, pemberitahuan). Dihitung dari definisi dan paket di peramban saja; tidak membuat
 * permohonan dan tidak mengirim notifikasi. Aturannya mengikuti mesin alur (kartu tertutup isian baku, verifikasi
 * dilewati bila tidak ada isian diperiksa, penutupan oleh tim).
 */

export type Viewpoint = 'opd' | 'internal';
export interface PointCard { card: CardDef; team: { name: string; color: string }; note?: string }
export interface PointView {
    title: string; who: string; summary: string;
    cards: PointCard[]; items: string[]; actions: string[]; inputs: string[]; outputs: string[]; notify: string[];
}

const SERVICE = { name: 'Isian layanan', color: 'violet' };

export function pointFor(def: Definition, teams: TeamInfo[], nodeId: string, view: Viewpoint): PointView | null {
    const pkgs: Record<string, PackageInfo> = Object.fromEntries(teams.flatMap((t) => t.packages.map((p) => [p.code, p])));
    const teamOf = (code: string) => teams.find((t) => t.code === code);
    const ph = def.phases.find((p) => nodeId.startsWith(`${p.key}.`) || p.stages.some((s) => s.key === nodeId) || (p.gap_stages ?? []).some((s) => s.key === nodeId));
    if (!ph) return null;
    const pi = def.phases.indexOf(ph);
    const fields = fieldsUpTo(def, ph.key);
    const empty: PointView = { title: '', who: '', summary: '', cards: [], items: [], actions: [], inputs: [], outputs: [], notify: [] };
    const itemNames = (p: PhaseDef) => (p.items === undefined ? (pi === 0 ? def.phases.flatMap((x) => x.stages) : []) .flatMap((s) => pkgs[s.package]?.item_list ?? []).map((i) => i.name)
        : Object.values(pkgs).flatMap((pk) => pk.item_list).filter((i) => p.items!.includes(i.id)).map((i) => i.name));
    const serviceCards = (p: PhaseDef): PointCard[] => (p.service_cards ?? []).map((c) => ({ card: { title: c.title, description: c.description, kind: 'request', show_when: 'submission', components: c.components }, team: SERVICE }));
    const pkgCards = (st: StageDef, when: string[]): PointCard[] => (pkgs[st.package]?.cards ?? []).filter((c) => when.includes(c.show_when) && !(st.asked_up_front && c.show_when === 'stage_start' && c.kind === 'request'))
        .map((c) => ({ card: { ...c, kind: c.kind as CardDef['kind'] }, team: { name: teamOf(st.team)?.name ?? st.team, color: teamOf(st.team)?.color ?? 'slate' },
            note: c.show_when !== 'complete' && covers(fields, c.components) ? 'Tidak muncul: isian wajibnya sudah dari kartu layanan' : undefined }));
    const verTeam = 'Tim Verifikasi';

    if (nodeId === `${ph.key}.entry`) {
        const first = pi === 0;
        const opening = ph.opened_by === 'opd';
        return { ...empty,
            title: first ? 'Pengajuan OPD' : opening ? `Titik tunggu: ${ph.opening_card?.title || 'kartu pembuka'}` : 'Fase dibuka otomatis',
            who: 'OPD',
            summary: first ? 'Formulir: judul dan kartu layanan dulu (surat permohonan), lalu item kebutuhan, lalu tinjau dan kirim.'
                : opening ? `OPD mengisi kartu layanan fase ini lalu menekan "${ph.opening_card?.title || 'kartu pembuka'}". ${flowFeature('pengingat_titik_tunggu') ? `Pengingat tiap ${ph.wait?.remind_days ?? 14} hari, batas ${ph.wait?.deadline_days ?? 90} hari. ` : ''}Tim Verifikasi bisa menutup "tidak dilanjutkan".`
                    : 'Tidak ada tindakan OPD; fase langsung berjalan setelah fase sebelumnya selesai.',
            cards: view === 'opd' && ph.opened_by !== 'auto' ? [...serviceCards(ph), ...(first ? ph.stages.flatMap((s) => pkgCards(s, ['submission'])) : [])] : [],
            items: ph.opened_by !== 'auto' ? itemNames(ph) : [],
            notify: first ? [needsVerification(def, ph) ? `${verTeam}: berkas masuk` : 'Tim tahap pertama: tugas baru siap'] : opening ? ['OPD: lanjutkan ke fase berikutnya (saat fase sebelumnya selesai)'] : [] };
    }
    if (nodeId === verKey(ph.key)) {
        const need = needsVerification(def, ph);
        const checked = (ph.service_cards ?? []).flatMap((c) => c.components.filter((x) => x.verify).map((x) => `${x.label}${x.verify_hint ? ` — ${x.verify_hint}` : ''}`));
        const optional = ph.stages.filter((s) => s.optional).map((s) => `${s.name}${s.optional_field && flowFeature('opsional_ikut_isian') ? ' (mengikuti jawaban OPD)' : ''}`);
        return { ...empty, title: 'Verifikasi berkas', who: verTeam,
            summary: !need ? (def.verification_mode === 'auto' ? 'Diloloskan otomatis (layanan darurat).' : 'Dilewati: tidak ada isian bertanda periksa.') : 'Tim Verifikasi memeriksa isian bertanda dan memilih tahap opsional.',
            inputs: view === 'internal' ? checked : [],
            actions: view === 'internal' && need ? ['Berkas lengkap, teruskan ke tim', ...(optional.length ? [`Klasifikasi tahap opsional: ${optional.join(', ')}`] : []), 'Kembalikan ke OPD (kartu Perbaikan berkas)', 'Tolak permohonan'] : [],
            notify: need ? ['OPD: berkas lengkap / perbaikan berkas', 'Tim tahap berikutnya: tugas baru siap'] : [] };
    }
    if (nodeId === konsKey(ph.key)) {
        const official = ph.stages.flatMap((s) => (pkgs[s.package]?.outputs ?? []).filter((o) => o.official).map((o) => `${o.label} (${s.name})`));
        const team = ph.closing === 'team';
        return { ...empty, title: team ? 'Penutupan oleh tim' : `Titik resmi: ${ph.result_label || 'hasil resmi'}`, who: team ? 'Tim tahap' : verTeam,
            summary: team ? 'Fase selesai begitu tahap tim selesai; pesan tim untuk OPD menjadi isi hasil.' : 'Tim Verifikasi mengunggah dokumen administrasi; lampiran teknis dari tim ikut otomatis.',
            actions: view === 'internal' && !team ? ['Kirim hasil resmi (berkas atau tautan)', 'Perbarui dokumen bila keliru'] : [],
            outputs: official,
            notify: ['OPD: hasil resmi terbit', ...(def.phases[pi + 1] ? [def.phases[pi + 1].opened_by === 'opd' ? 'OPD: bisa membuka fase berikutnya' : 'Fase berikutnya dibuka otomatis'] : ['Permohonan selesai'])] };
    }
    const st = [...ph.stages, ...(ph.gap_stages ?? [])].find((s) => s.key === nodeId);
    if (!st) return null;
    const pkg = pkgs[st.package];
    const team = teamOf(st.team);
    const fromOpd = (def.phases.slice(0, pi + 1).flatMap((p) => p.service_cards ?? []).flatMap((c) => c.components))
        .filter((x) => !isDisplay(x) && (!flowFeature('penerima_isian') || (x.recipients ?? []).includes(st.team) || (x.field && (pkg?.cards ?? []).some((c) => c.components.some((y) => y.field === x.field)))))
        .map((x) => `${x.label}${x.secret ? ' (rahasia)' : ''}`);
    return { ...empty, title: st.name, who: team?.name ?? st.team,
        summary: `${st.optional ? 'Tahap opsional. ' : ''}${(ph.gap_stages ?? []).includes(st) ? 'Berjalan di masa jeda. ' : ''}Paket: ${pkg?.name ?? '—'}.`,
        cards: view === 'opd' ? pkgCards(st, ['stage_start', 'complete']) : [],
        inputs: view === 'internal' ? [...fromOpd.map((x) => `Dari OPD: ${x}`), ...(pkg?.inputs ?? []).map((r) => `Dari tim lain: ${r}`)] : [],
        outputs: (pkg?.outputs ?? []).map((o) => `${o.label}${o.required ? ' (wajib)' : ''}${o.official ? ', lampiran resmi' : ''}`),
        actions: view === 'internal' ? ['Mulai kerjakan', ...((pkg?.cards ?? []).some((c) => c.show_when === 'manual') ? ['Munculkan kartu manual'] : []), 'Pesan ke OPD', 'Tandai selesai', 'Kembalikan ke tahap sebelumnya', 'Alihkan ke anggota lain'] : [],
        notify: [`${team?.name ?? st.team}: tugas baru siap`, ...((pkg?.cards ?? []).some((c) => c.show_when === 'complete') ? ['OPD: kartu informasi saat tahap selesai'] : [])] };
}
