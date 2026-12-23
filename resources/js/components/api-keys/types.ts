/** Tipe data halaman Akses API, sesuai App\Http\Controllers\Admin\ApiKeyController. */
export interface ApiKeyRow {
    id: number; module: 'layanan' | 'agen' | 'aplikasi'; name: string; owner?: string | null; prefix: string; level: number; service_ids: number[] | null; rate_per_minute: number;
    user_id?: number | null; user?: string | null; content_key_id?: number | null; content_key?: string | null;
    packages?: string[] | null; min_version?: string | null; devices?: number;
    webhook_url?: string | null; webhook_error?: string | null; webhook_failed_at?: string | null;
    expires_at?: string | null; last_used_at?: string | null; state: 'active' | 'suspended' | 'revoked'; blocked?: string | null;
}
export interface Level { level: number; label: string; description: string }
export interface BotService { id: number; name: string; bot_mode: 'intake' | 'full' }
export interface AccountOption { id: number; name: string; unit?: string | null }
export interface PackageOption { key: string; label: string; description: string }
export interface KeyOptions { packages: PackageOption[]; levels: Level[]; services: BotService[]; accounts: AccountOption[]; contentKeys: ApiKeyRow[] }
