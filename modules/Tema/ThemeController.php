<?php

namespace Modules\Tema;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Support\Theme;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Pengaturan tema dengan pilihan siap pakai dan pratinjau. Kewenangan tampilan.kelola, sama dengan Identitas portal. */
class ThemeController extends Controller
{
    private const PRESETS = [
        ['nama' => 'Navy dan emas', 'utama' => '#13213F', 'aksen' => '#F2B33D'],
        ['nama' => 'Hijau hutan', 'utama' => '#123B2C', 'aksen' => '#F0C04A'],
        ['nama' => 'Marun', 'utama' => '#4A1220', 'aksen' => '#F2C14E'],
        ['nama' => 'Biru laut', 'utama' => '#0B3A53', 'aksen' => '#5CD1C8'],
        ['nama' => 'Arang', 'utama' => '#24272E', 'aksen' => '#F4A259'],
    ];

    public function edit()
    {
        return Inertia::render('modul::tema/Theme', ['theme' => Theme::current(), 'presets' => self::PRESETS, 'defaults' => Theme::DEFAULTS]);
    }

    public function update(Request $request)
    {
        $d = $this->validated($request);
        Theme::save($d);
        Activity::log(null, 'theme', "Tema portal diubah: {$d['utama']}, {$d['aksen']}, sudut {$d['sudut']}.", true);

        // Muat penuh: variabel warna ada di kepala halaman, bukan di data Inertia.
        return Inertia::location('/admin/tema');
    }

    public function preview(Request $request)
    {
        $d = $this->validated($request);

        return ['variabel' => (object) Theme::variables($d), 'peringatan' => Theme::warnings($d)];
    }

    private function validated(Request $request): array
    {
        $color = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        return $request->validate(['utama' => $color, 'aksen' => $color, 'sudut' => ['required', Rule::in(array_keys(Theme::CORNERS))]],
            ['utama.regex' => 'Tulis warna seperti #13213F.', 'aksen.regex' => 'Tulis warna seperti #F2B33D.']);
    }
}
