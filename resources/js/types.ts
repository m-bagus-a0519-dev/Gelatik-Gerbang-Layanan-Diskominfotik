/** Tipe data bersama yang dikirim server lewat Inertia (pengguna, ringkasan permohonan, definisi layanan, kartu). */
export type Role = 'superadmin' | 'pimpinan' | 'admin_web' | 'pegawai' | 'opd';

export interface NavItem { key: string; label: string; href: string; icon: string; group?: string }

export interface AuthUser {
    id: number; name: string; email: string; title?: string | null; role: Role; role_label: string;
    teams: { id: number; name: string; code: string; role: 'anggota' | 'koordinator' }[];
    can: { work: boolean; verify: boolean; coordinate: boolean; supervise: boolean };
    supervision_label?: string | null;
    /** Tingkat akses akun OPD (docs/18); null untuk peran lain. */
    opd_level?: 'unconfirmed' | 'unverified' | 'verified' | 'admin' | null;
    opd: { id: number; name: string; short?: string | null } | null;
}

export interface DemoAccount { email: string; name: string; group: string; unit?: string | null }

export interface NotificationItem { id: string; title: string; body: string; url?: string; tone?: string; read: boolean; created_at: string }

/** Identitas portal dari App\Support\Branding; logo null = logo bawaan. */
export interface Brand { name: string; subtitle: string; institution: string; contact?: string; logo: string | null }

/** Teks hero halaman depan dari App\Support\HeroText. */
export interface Hero { badge: string; title: string; highlight: string; description: string }

export interface SharedProps {
    [key: string]: unknown;
    hero: Hero;
    app: Brand & { demo: boolean; demo_warning?: boolean; mail_ready?: boolean };
    auth: { user: AuthUser; nav: NavItem[]; demo_accounts?: DemoAccount[] } | null;
    notifications: { unread: number; latest: NotificationItem[] } | null;
    features: string[];
    slots?: Record<string, { component: string; props: Record<string, unknown> }[]>;
    upload: { max_kb: number; label: string; types: Record<string, string[]> };
    flash: { success?: string | null; error?: string | null; credential?: { name: string; email: string; role: string; password: string } | null; api_key?: { name: string; key: string | null; secret: string | null } | null };
    errors: Record<string, string>;
}

export interface RequestSummary {
    id: number; ticket_no: string | null; title: string; status: string; status_label: string;
    /** Status untuk lencana: sama dengan status, kecuali semua langkah aktif sedang menunggu OPD. */
    display_status?: string;
    is_emergency?: boolean; is_stalled?: boolean;
    can_inquire?: boolean; inquiry_teams?: { id: number; name: string }[];
    service: { id: number; name: string; icon: string; code: string };
    opd: { id: number; name: string; short?: string | null };
    progress: number; phase?: string | null; phase_count: number; phase_position?: number | null;
    active_stages: { id?: number; name: string; status: string; team_id?: number; team: string; color: string; assignee?: string | null }[];
    /** Nama pengaju; hanya dikirim ke Admin OPD. */
    applicant?: string | null;
    /** Jalur masuk: account (akun OPD) atau letter (surat resmi). */
    channel?: string;
    submitted_at?: string | null; updated_at?: string | null;
}

export interface Paginated<T> {
    data: T[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

/** Nilai satu isian kartu yang dikirim OPD: teks, ya/tidak, atau daftar pilihan (jenis pilih beberapa). */
export type CardValue = string | boolean | string[] | Record<string, string>[];

export type ComponentType = 'note' | 'text' | 'upload' | 'choice' | 'multi' | 'date' | 'time' | 'number' | 'url' | 'email' | 'toggle' | 'table' | 'heading' | 'info';
/** Komponen tampilan saja (judul bagian, teks info): tidak punya nilai dan tidak diisi OPD. */
export const DISPLAY_TYPES: ComponentType[] = ['heading', 'info'];
export const isDisplay = (c: { type: string }) => (DISPLAY_TYPES as string[]).includes(c.type);

export interface CardComponent {
    key: string; type: ComponentType; label: string; required?: boolean; options?: string[]; template_id?: number | null;
    min?: number | null; max?: number | null; unit?: string | null; hint?: string | null;
    /** Isian baku (config workflow.standard_fields), nilai awal otomatis, batas jenis/ukuran berkas. */
    field?: string | null; prefill?: string | null;
    /** Penyusun alur: kebutuhan tugas tim yang dijawab isian ini. */
    need?: string; accept?: string[] | null; max_kb?: number | null;
    /** Khusus kartu layanan: tim penerima, tanda periksa Tim Verifikasi, rahasia. */
    recipients?: string[]; verify?: boolean; verify_hint?: string | null; secret?: boolean;
    /** Jawabannya dipakai sebagai judul permohonan (App\Workflow\TitleQuestion). */
    as_title?: boolean;
    /** Tabel isian berulang: kolom dan batas baris. */
    columns?: { key: string; label: string; type: 'text' | 'number' | 'date' }[]; max_rows?: number | null;
    /** Isian bersyarat: tampil bila isian lain di kartu yang sama bernilai tertentu. */
    show_if?: { key: string; value: string | boolean } | null;
    template?: { name: string; url: string } | null;
    initial?: string | null;
    hidden?: 'expired' | 'restricted';
    value?: unknown;
    /** Perbaikan berkas: jawaban lama di formulir perbaikan, dan tanda di pertanyaan asli yang jawabannya sudah diganti. */
    before?: unknown; repaired?: boolean;
}

/** Kartu layanan: milik versi layanan, disusun admin website, tampil saat pengajuan atau saat OPD membuka fase. */
export interface ServiceCardDef { key: string; title: string; description?: string | null; components: CardComponent[] }

export interface StageDef {
    key: string; team: string; package: string; name: string; optional?: boolean; optional_hint?: string; after?: string[];
    /** Tahap opsional yang mengikuti isian ya/tidak kartu layanan: "kunciKartu.kunciIsian". */
    optional_field?: string | null;
    /** Disusun sejak docs/28 R0: formulir tugas "saat langkah mulai" tidak muncul sendiri lagi. */
    asked_up_front?: boolean;
    /** Kotak OPD di tengah alur (docs/28 R10): OPD mengisi formulirnya sendiri, tanpa tim dan tugas. */
    type?: 'team' | 'opd'; form?: ServiceCardDef;
}
export interface PhaseDef {
    key: string; name: string; opened_by: 'submission' | 'opd' | 'auto';
    opening_card?: { title?: string; description?: string };
    ver_cards?: number[]; result_label?: string; on_complete?: { inventory_status?: string };
    stages: StageDef[]; gap_stages?: StageDef[];
    service_cards?: ServiceCardDef[]; items?: number[];
    /** Penutupan fase: Tim Verifikasi mengonsolidasi (bawaan) atau tim menutup sendiri. */
    closing?: 'verification' | 'team';
    /** Penyusun alur: kotak Tim Verifikasi ada di awal bagian ini. */
    verify?: boolean;
    /** Layanan darurat sejak docs/28 R2: berkas tetap diperiksa, bersamaan dengan tim teknis. */
    verify_always?: boolean;
    /** Titik tunggu: pengingat ke OPD dan batas waktu (hari). */
    wait?: { remind_days?: number; deadline_days?: number };
}
export interface Definition { verification_mode: 'manual' | 'auto'; phases: PhaseDef[] }
export interface Layout { nodes?: Record<string, { x: number; y: number }> }
