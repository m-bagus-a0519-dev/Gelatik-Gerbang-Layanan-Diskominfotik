import type { Tone } from '@/lib/utils';
import type { SupervisionMode } from './SupervisionScopeFields';

/** Bentuk data halaman Akun pengguna/Akun OPD (App\Support\AccountPresenter). */
export interface Membership { team_id: number | ''; role: 'anggota' | 'koordinator' }

export interface Account {
    id: number; name: string; email: string; role: string; role_label: string; title?: string | null; opd_id?: number | null; is_active: boolean;
    unit?: string | null; memberships?: Membership[];
    supervision_mode?: SupervisionMode; supervision_bidangs?: string[]; supervision_team_ids?: number[]; supervision_label?: string | null;
    capabilities?: string[];
    /** Khusus akun OPD (App\Support\OpdAccounts::level). */
    level?: { key: 'unconfirmed' | 'unverified' | 'verified' | 'admin'; label: string; tone: Tone } | null;
    requests?: number | null; nip?: string | null; nip_duplicate?: boolean; phone?: string | null;
}

export interface AccountOptions {
    roles: { value: string; label: string }[];
    teams: { id: number; name: string; full_name: string; kind: string; bidang?: string | null }[];
    bidangs: string[];
    opds: { id: number; name: string }[];
    canSupervision: boolean;
}

export interface CapabilityOption { value: string; label: string; description: string }
