<?php

namespace App\Support;

use App\Models\Service;
use Illuminate\Support\Str;

/** Titik awal layanan baru di penyusun (templat pola A–D, dengan kartu layanan surat permohonan) dan kode layanan otomatis. */
final class ServiceTemplates
{
    public static function definition(string $code): array
    {
        // Layanan baru langsung punya kartu layanan "Surat permohonan" dan daftar item per fase (kosong).
        $surat = ['key' => 'surat', 'title' => 'Surat permohonan', 'description' => 'Surat resmi dari Kepala Perangkat Daerah.', 'components' => [
            ['key' => 'surat', 'type' => 'upload', 'label' => 'Surat permohonan bertanda tangan', 'required' => true, 'field' => 'surat_permohonan', 'accept' => ['PDF'], 'verify' => true],
            ['key' => 'ringkasan', 'type' => 'note', 'label' => 'Ringkasan kebutuhan', 'required' => true, 'field' => 'ringkasan_kebutuhan'],
        ]];
        $f1 = fn (array $stages, array $extra = []) => ['key' => 'f1', 'name' => 'Pelaksanaan', 'opened_by' => 'submission', 'result_label' => 'Hasil layanan',
            'service_cards' => [$surat], 'items' => [], 'stages' => $stages] + $extra;

        return ['verification_mode' => 'manual', 'phases' => match ($code) {
            'A' => [$f1([['key' => 'tahap_1', 'team' => '', 'package' => '', 'name' => 'Langkah tim', 'after' => ['ver']]])],
            'B' => [$f1([['key' => 'tahap_1', 'team' => '', 'package' => '', 'name' => 'Langkah tim 1', 'after' => ['ver']], ['key' => 'tahap_2', 'team' => '', 'package' => '', 'name' => 'Langkah tim 2', 'after' => ['tahap_1']]])],
            'C' => [$f1([['key' => 'tahap_1', 'team' => '', 'package' => '', 'name' => 'Langkah paralel 1', 'after' => ['ver']], ['key' => 'tahap_2', 'team' => '', 'package' => '', 'name' => 'Langkah paralel 2', 'after' => ['ver']]])],
            'D' => [$f1([['key' => 'tahap_1', 'team' => '', 'package' => '', 'name' => 'Langkah tim', 'after' => ['ver']]]),
                ['key' => 'f2', 'name' => 'Bagian lanjutan', 'opened_by' => 'opd', 'opening_card' => ['title' => 'Lanjutkan ke bagian berikutnya'], 'result_label' => 'Hasil akhir', 'items' => [], 'stages' => []]],
            default => [$f1([])],
        }];
    }

    /**
     * S-5: kode layanan (tampil di URL /layanan/{kode}/ajukan) dari huruf awal kata nama layanan, bukan acak.
     * "Publikasi data aplikasi" → PDA; bila sudah dipakai → PDA2, PDA3, dst.
     */
    public static function codeFor(string $name): string
    {
        $skip = ['dan', 'atau', 'untuk', 'di', 'ke', 'dari', 'yang', 'pada', 'dengan', 'the', 'of'];
        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', Str::ascii($name)) ?: [], fn ($w) => $w !== '' && ! in_array(strtolower($w), $skip, true)));
        $base = strtoupper(implode('', array_map(fn ($w) => $w[0], $words)));
        if (strlen($base) < 2) {
            $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)), 0, 4)) ?: 'LYN';
        }
        $base = substr($base, 0, 8);
        $code = $base;
        for ($n = 2; Service::withTrashed()->where('code', $code)->exists(); $n++) {
            $code = $base.$n;
        }

        return $code;
    }
}
