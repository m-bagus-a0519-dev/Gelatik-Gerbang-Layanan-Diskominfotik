<?php

namespace App\Support;

use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\SiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Layanan unggulan (docs/16 §3a):
 * - Admin dapat mengaktifkan/menonaktifkan tampilan layanan unggulan secara terpisah di desktop dan di HP.
 * - Urutan mengikuti featured_order; bila tidak ada yang dipilih, fallback ke 6 terpopuler 90 hari (cache harian)
 *   atau kosong (tampil per kategori).
 * - Menyediakan layanan terakhir yang diajukan satu OPD ("Terakhir Anda ajukan").
 */
final class FeaturedServices
{
    public const POPULAR_CACHE_KEY = 'portal_featured_popular_90d_v1';

    /** @return array{show_desktop: bool, show_mobile: bool, fallback: 'popular'|'category'} */
    public static function settings(): array
    {
        $fallback = SiteSetting::read('featured_fallback', 'popular');

        return [
            'show_desktop' => SiteSetting::read('featured_show_desktop', '1') === '1',
            'show_mobile' => SiteSetting::read('featured_show_mobile', '1') === '1',
            'fallback' => in_array($fallback, ['popular', 'category'], true) ? $fallback : 'popular',
        ];
    }

    /** Simpan pengaturan opsi tampil & fallback layanan unggulan. */
    public static function saveSettings(bool $showDesktop, bool $showMobile, string $fallback): void
    {
        SiteSetting::putMany([
            'featured_show_desktop' => $showDesktop ? '1' : '0',
            'featured_show_mobile' => $showMobile ? '1' : '0',
            'featured_fallback' => in_array($fallback, ['popular', 'category'], true) ? $fallback : 'popular',
        ]);
    }

    /** Jumlah pengajuan per service_id dalam 90 hari terakhir (cache harian). */
    public static function popularCounts90d(): array
    {
        return Cache::remember(self::POPULAR_CACHE_KEY, now()->addHours(24), fn () => ServiceRequest::query()
            ->selectRaw('service_id, count(*) as n')
            ->where('status', '!=', 'draft')
            ->where('submitted_at', '>=', now()->subDays(90))
            ->groupBy('service_id')
            ->pluck('n', 'service_id')
            ->map(fn ($v) => (int) $v)
            ->all());
    }

    public static function clearPopularCache(): void
    {
        Cache::forget(self::POPULAR_CACHE_KEY);
    }

    /**
     * Daftar layanan unggulan efektif (maksimal $limit, bawaan 6 untuk HP & desktop).
     * Bila tidak ada layanan ditandai featured:
     * - fallback = 'popular': 6 layanan aktif paling sering diajukan 90 hari terakhir;
     * - fallback = 'category': daftar kosong (halaman menampilkan per kategori saja).
     */
    public static function list(int $limit = 6): Collection
    {
        $active = Service::where('is_active', true)
            ->whereNotNull('active_version_id')
            ->get(['id', 'code', 'name', 'icon', 'category', 'description', 'estimate_label', 'featured', 'featured_order', 'is_fast']);

        $picked = $active->where('featured', true)
            ->sortBy(fn (Service $s) => [$s->featured_order, $s->name])
            ->take($limit)
            ->values();

        if ($picked->isNotEmpty()) {
            return $picked;
        }

        if (self::settings()['fallback'] === 'category') {
            return collect();
        }

        $counts = self::popularCounts90d();

        return $active
            ->sortBy(fn (Service $s) => [-($counts[$s->id] ?? 0), $s->name])
            ->take($limit)
            ->values();
    }

    /** Layanan terakhir yang diajukan oleh akun ini (bukan milik rekan satu OPD). */
    public static function lastRequestedBy(User $u): ?array
    {
        $req = ServiceRequest::with('service:id,code,name,is_active,active_version_id')
            ->where('user_id', $u->id)
            ->where('opd_id', $u->opd_id)
            ->where('status', '!=', 'draft')
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        if (! $req || ! $req->service || ! $req->service->is_active || ! $req->service->active_version_id) {
            return null;
        }

        return [
            'code' => $req->service->code,
            'name' => $req->service->name,
        ];
    }
}
