import type { Catalogs, Group } from '@/components/apply/types';
import type { Tone } from '@/lib/utils';
import type { CardComponent, Definition, Layout, RequestSummary } from '@/types';

/** Tipe data halaman permohonan, sesuai keluaran App\Support\RequestPresenter dan StageActionsPresenter. */

/** Jawaban OPD yang bisa diminta diganti (App\Workflow\AnswerRepair). */
export interface AnswerRef { ref: string; card: string; label: string; type: string }

export type Action =
    | { type: 'verify'; optional: { key: string; name: string; hint?: string | null; suggested?: boolean | null }[]; checks?: (CardComponent & { card: string })[] }
    | { type: 'return_to_opd'; fields: AnswerRef[] } | { type: 'reject'; has_account: boolean } | { type: 'accept' }
    | { type: 'show_card'; cards: { id: number; title: string; kind: string }[] }
    | { type: 'message' } | { type: 'decide_items' }
    | { type: 'complete'; blocked: boolean; info_card: boolean; next?: NextRequirement[]; outputs?: { key: string; label: string; required?: boolean; official?: boolean }[] }
    | { type: 'send_back'; targets: { key: string; name: string; team: string; /** Tujuan ini berujung ke OPD, jadi jawaban yang salah bisa ditunjuk. */ asks_opd: boolean }[]; fields: AnswerRef[] }
    | { type: 'dismiss_notice' } | { type: 'resolve_review'; outputs?: { key: string; label: string; required?: boolean; official?: boolean }[] }
    | { type: 'consolidate'; result_label: string; is_last: boolean; next?: string | null; attachments: OutputData[] }
    | { type: 'reassign'; current?: number | null; members: { id: number; name: string }[] }
    | { type: 'skip_stage' };

export type ActionOf<T extends Action['type']> = Extract<Action, { type: T }>;

export interface StageData {
    id: number; key: string; phase: string; type: string; name: string; status: string; optional: boolean; selected: boolean | null; gap: boolean;
    after: string[]; team: { id: number; name: string; code: string; color: string }; package?: string | null; notice?: string | null;
    handover_note?: string | null; review?: { from?: string | null; note?: string | null } | null;
    started_at?: string | null; completed_at?: string | null; assignee?: string | null; can_act: boolean; actions: Action[];
    /** Bagian sub-tim, penunjukan, dan draf formulir hasil (null untuk OPD dan tahap bukan tim). */
    work?: StageWork | null;
    /** Isian kartu layanan yang diteruskan ke tahap ini (penerima atau isian baku paketnya). Kosong untuk OPD. */
    inputs?: { card: string; status: string; components: CardComponent[] }[];
    /** Keluaran yang dilampirkan tahap ini; masukan dari tim lain yang dibutuhkan paketnya (internal saja). */
    outputs?: OutputData[];
    needs?: { ref: string; label: string; package: string; outputs: OutputData[] }[];
    notes?: { key: string; from: string; team: string; note: string }[];
    /** Tulisan tugas langkah ini: detail permintaan dan syarat (docs/28 R0). */
    texts?: { detail?: string | null; requirements?: string | null } | null;
    /** Pilihan yang ditawarkan ke OPD untuk langkah ini tetapi tidak dipilih. */
    unchosen?: string[];
    /** Kiriman semua tim sebelumnya di jalurnya, terdekat lebih dulu (docs/28 R4). */
    received?: { key: string; from: string; team: string; outputs: OutputData[] }[];
    /** Total waktu menunggu OPD (detik), tidak dihitung sebagai waktu tim. */
    opd_wait_seconds?: number;
}

export interface Person { id: number; name: string }
export interface Draft { note?: string | null; info_status?: string | null; info_message?: string | null; links?: Record<string, string>; texts?: Record<string, string>; saved_by?: string | null; saved_at?: string | null }
export interface WorkPart {
    key: string; name: string; team: string; team_id: number; status: 'pending' | 'done' | 'skipped';
    outputs: { key: string; label: string; required?: boolean; official?: boolean }[];
    designated: Person[]; i_am_designated: boolean; by?: string | null; at?: string | null; note?: string | null; skip_reason?: string | null; draft?: Draft | null;
    can_complete: boolean; can_skip: boolean; can_designate: boolean; candidates: Person[];
}
export interface StageWork { designated: Person[]; i_am_designated: boolean; draft?: Draft | null; can_designate: boolean; candidates: Person[]; parts: WorkPart[]; next?: NextRequirement[] }

export interface OutputData {
    id: number; key: string; label: string; official: boolean; file?: string | null; size?: number; link?: string | null;
    download?: string | null; by?: string | null; created_at: string;
    /** Tulisan antartim (tidak pernah dikirim ke OPD) dan tanda sudah diganti kiriman baru. */
    text?: string | null; replaced?: boolean;
}

export interface CardData {
    id: number; title: string; description?: string | null; kind: 'request' | 'info'; purpose: string; status: string;
    info_status?: string | null; message?: string | null;
    stage: { key: string; name: string; phase: string; team: string; color: string; type: string } | null;
    components: CardComponent[]; can_respond: boolean; can_close?: boolean; close_reason?: string | null; responded_at?: string | null; created_at: string;
    /** Item kebutuhan yang ditawarkan di kartu pembuka fase (hanya untuk OPD yang bisa mengisi). */
    offer?: { groups: Group[]; catalogs: Catalogs } | null;
}

export interface PhaseData { key: string; name: string; position: number; status: string; opened_by: string; result_label?: string | null }

export interface ItemData {
    id: number; stage_key: string; name: string; package: string; fields: { key: string; label: string; type: string }[]; data: Record<string, string>;
    catalog?: { name: string; app: string; opd: string } | null; decision?: string | null; decision_note?: string | null; can_decide: boolean;
}

export interface ResultData {
    id: number; title: string; phase: string; file?: string | null; link?: string | null; note?: string | null; message?: string | null; can_message?: boolean; sender?: string; created_at: string; download?: string | null;
    /** Sudah diganti hasil terbitan ulang; lampiran teknis dari tim; Tim Verifikasi bisa menerbitkan ulang. */
    replaced?: boolean; attachments?: OutputData[]; can_reissue?: boolean;
}

export interface ActivityData { id: number; action: string; description: string; internal: boolean; user?: string; role?: string; created_at: string }

export interface InquiryData {
    id: number; kind: string; message: string; from: string; team?: string; answer?: string | null; answered_by?: string | null;
    answered_at?: string | null; created_at: string; can_answer: boolean;
}

/** Asal permohonan tanpa akun (surat resmi atau bot); kontak dan tautan hanya untuk yang berhak (App\\Support\\LetterPresenter). */
export interface LetterInfo {
    source: 'letter' | 'bot'; via?: string | null;
    number: string; date: string | null; signatory?: string | null; scan: string | null; scan_name?: string | null; entered_by?: string | null;
    contact_name: string; contact_email?: string | null; contact_phone?: string | null; can_manage_link: boolean; link?: string | null;
}

export interface RequestDetail {
    request: RequestSummary & { user: string; letter?: LetterInfo | null; applicant_level?: { label: string; tone: Tone } | null; current_phase: string; completed_at?: string | null; can_cancel: boolean; can_close_wait?: boolean; can_inquire: boolean; viewing_as_supervisor?: boolean; verification_mode: string };
    phases: PhaseData[]; stages: StageData[]; definition: Definition; teamNames?: Record<string, string>; layout?: Layout | null; items: ItemData[]; cards: CardData[];
    results: ResultData[]; activities: ActivityData[]; inquiries: InquiryData[]; inquiry_teams: { id: number; name: string }[];
}

/** Syarat tim berikutnya menurut garis, ditampilkan di dialog selesai. */
export interface NextRequirement { name: string; team: string; requirements: string }
