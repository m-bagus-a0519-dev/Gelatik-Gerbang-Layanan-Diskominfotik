<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Service;
use App\Support\FeaturedServices;
use App\Support\HeroText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Pengaturan Layanan unggulan (admin website & superadmin, docs/16 §3a):
 * teks hero halaman depan, opsi menampilkan layanan unggulan di desktop / HP, fallback bila kosong, urutan, perkiraan lama, dan tanda cepat.
 */
class FeaturedServiceController extends Controller
{
    public function index()
    {
        $counts = FeaturedServices::popularCounts90d();
        $services = Service::where('is_active', true)
            ->whereNotNull('active_version_id')
            ->orderByDesc('featured')
            ->orderBy('featured_order')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category', 'icon', 'estimate_label', 'featured', 'featured_order', 'is_fast'])
            ->map(fn (Service $s) => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'category' => $s->category, 'icon' => $s->icon,
                'estimate_label' => $s->estimate_label ?? '', 'featured' => (bool) $s->featured,
                'featured_order' => (int) $s->featured_order, 'is_fast' => (bool) $s->is_fast,
                'requests_90d' => $counts[$s->id] ?? 0,
            ])->values();

        return Inertia::render('Services/Featured', [
            'services' => $services,
            'settings' => FeaturedServices::settings(),
            'heroDefaults' => config('portal.hero'),
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'show_desktop' => 'required|boolean',
            'show_mobile' => 'required|boolean',
            'fallback' => 'required|in:popular,category',
            'services' => 'required|array',
            'services.*.id' => 'required|integer|exists:services,id',
            'services.*.featured' => 'required|boolean',
            'services.*.featured_order' => 'required|integer|min:0|max:999',
            'services.*.estimate_label' => 'nullable|string|max:60',
            'services.*.is_fast' => 'required|boolean',
            'hero' => 'sometimes|array',
            'hero.badge' => 'nullable|string|max:80',
            'hero.title' => 'nullable|string|max:60',
            'hero.highlight' => 'nullable|string|max:60',
            'hero.description' => 'nullable|string|max:300',
        ]);

        DB::transaction(function () use ($d) {
            FeaturedServices::saveSettings((bool) $d['show_desktop'], (bool) $d['show_mobile'], $d['fallback']);
            HeroText::save($d['hero'] ?? []);
            foreach ($d['services'] as $row) {
                Service::whereKey($row['id'])->update([
                    'featured' => (bool) $row['featured'],
                    'featured_order' => (int) $row['featured_order'],
                    'estimate_label' => isset($row['estimate_label']) && trim($row['estimate_label']) !== '' ? trim($row['estimate_label']) : null,
                    'is_fast' => (bool) $row['is_fast'],
                ]);
            }
        });

        $pickedCount = collect($d['services'])->where('featured', true)->count();
        Activity::log(
            null,
            'featured_services_updated',
            "Pengaturan layanan unggulan disimpan ({$pickedCount} dipilih; desktop: ".($d['show_desktop'] ? 'tampil' : 'sembunyi').', HP: '.($d['show_mobile'] ? 'tampil' : 'sembunyi').", fallback: {$d['fallback']}).",
            true,
        );

        return back()->with('success', 'Pengaturan layanan unggulan disimpan.');
    }
}
