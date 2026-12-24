<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\SiteSetting;
use App\Support\Branding;
use App\Support\Theme;
use App\Workflow\TicketNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Identitas portal: superadmin mengubah nama, subjudul, nama instansi, dan logo. Logo dilayani publik (dipakai di halaman masuk). */
class BrandingController extends Controller
{
    public function edit()
    {
        return Inertia::render('Admin/Branding', [
            'brand' => Branding::data(),
            'defaults' => array_intersect_key(config('portal.branding'), array_flip(Branding::KEYS)) + ['ticket_prefix' => config('workflow.ticket_prefix')],
            'ticketPrefix' => TicketNumber::prefix(),
            'logoRules' => ['max_kb' => config('portal.branding.logo_max_kb'), 'mimes' => config('portal.branding.logo_mimes')],
        ]);
    }

    public function update(Request $request)
    {
        $request->merge($request->has('ticket_prefix') ? ['ticket_prefix' => strtoupper(trim((string) $request->input('ticket_prefix')))] : []);
        $d = $request->validate([
            // TB dipakai nomor titipan berkas.
            'ticket_prefix' => ['nullable', 'regex:/^[A-Z][A-Z0-9]{1,14}$/', 'not_in:TB'],
            'name' => 'nullable|string|max:40',
            'subtitle' => 'nullable|string|max:60',
            'institution' => 'nullable|string|max:150',
            'contact' => 'nullable|string|max:200',
            'logo' => [
                'nullable', 'file', 'image',
                'mimes:'.implode(',', config('portal.branding.logo_mimes')),
                'max:'.config('portal.branding.logo_max_kb'),
                'dimensions:min_width=32,min_height=32,max_width=2000,max_height=2000',
            ],
            'remove_logo' => 'boolean',
        ], ['logo.mimes' => 'Logo harus PNG, JPG, atau WEBP.', 'logo.dimensions' => 'Ukuran logo antara 32 dan 2000 piksel per sisi.',
            'ticket_prefix.regex' => 'Awalan tiket 2 sampai 15 huruf atau angka tanpa spasi, diawali huruf.', 'ticket_prefix.not_in' => 'TB sudah dipakai untuk nomor titipan berkas.']);

        Branding::saveTexts($d);
        if (array_key_exists('ticket_prefix', $d)) {
            $new = $d['ticket_prefix'] ?: config('workflow.ticket_prefix');
            $old = TicketNumber::prefix();
            if ($new !== $old) {
                SiteSetting::putMany(['ticket_prefix' => $new === config('workflow.ticket_prefix') ? null : $new]);
                Activity::log(null, 'branding', "Awalan nomor tiket diganti dari {$old} menjadi {$new}.", true);
            }
        }
        if ($request->hasFile('logo')) {
            Branding::saveLogo($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            Branding::removeLogo();
        }
        Activity::log(null, 'branding', 'Identitas portal diubah: '.Branding::get('name').'.', true);

        return back()->with('success', 'Identitas portal disimpan.');
    }

    /** Berkas logo untuk semua pengunjung, termasuk halaman masuk. 404 bila memakai logo bawaan. */
    public function logo()
    {
        $path = Branding::logoPath();
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Ikon PWA yang dibangkitkan dari logo Identitas portal (180/192/512/maskable-512). */
    public function pwaIcon(string $variant)
    {
        $path = Branding::pwaIconPath($variant);
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Manifest PWA dinamis mengikuti identitas portal (docs/14 §5–6): tanpa orientation, ada shortcuts, ikon dari logo bila ada. */
    public function manifest()
    {
        $brand = Branding::data();
        $name = $brand['name'] ?: config('portal.branding.name');
        $short = Str::limit($name, 18, '');
        $v = $brand['logo'] ? ('?v='.substr(md5($brand['logo']), 0, 8)) : '';
        $iconUrl = fn (string $variant, string $fallback) => Branding::pwaIconPath($variant) ? "/branding/icon/{$variant}{$v}" : $fallback;

        $payload = [
            'id' => '/',
            'name' => $name,
            'short_name' => $short,
            'description' => trim(($brand['subtitle'] ?? '').' — '.($brand['institution'] ?? ''), ' —'),
            'start_url' => '/?sumber=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#F4F6FA',
            'theme_color' => Theme::current()['utama'],
            'lang' => 'id',
            'icons' => [
                ['src' => $iconUrl('192', '/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $iconUrl('512', '/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $iconUrl('maskable-512', '/icons/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Beranda portal', 'short_name' => 'Beranda', 'url' => '/?sumber=pwa'],
                ['name' => 'Daftar permohonan', 'short_name' => 'Permohonan', 'url' => '/permohonan'],
            ],
        ];

        return response()->json($payload, 200, [
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
