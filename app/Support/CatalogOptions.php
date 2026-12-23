<?php

namespace App\Support;

use App\Models\CatalogApp;
use App\Models\Opd;

/**
 * Sumber daftar untuk isian katalog pada item kebutuhan (temuan B-5). Item memilih sumbernya di editor paket;
 * formulir OPD hanya menerima daftar dari sumber yang dipakai item layanan itu.
 */
final class CatalogOptions
{
    public const SOURCES = [
        'data_api' => 'Data/API di Inventaris SPBE',
        'aplikasi' => 'Semua aplikasi di Inventaris SPBE',
        'aplikasi_opd' => 'Aplikasi milik OPD pengaju',
    ];

    /** Sumber bawaan untuk item lama yang punya isian katalog tanpa sumber. */
    public const DEFAULT = 'data_api';

    /** @return array<string, array<int, array{id:int,label:string,app:string,opd:?string}>> */
    public static function lists(array $sources, ?Opd $opd): array
    {
        $out = [];
        foreach (array_unique($sources) as $src) {
            $q = CatalogApp::query()->orderBy('opd_name')->orderBy('name');
            match ($src) {
                'data_api' => $q->whereNotNull('data_description'),
                'aplikasi_opd' => $q->where('opd_name', $opd?->name ?? '-'),
                default => null,
            };
            $out[$src] = $q->get(['id', 'name', 'opd_name', 'data_description'])->map(fn ($a) => [
                'id' => $a->id, 'label' => $src === 'data_api' ? $a->data_description : $a->name, 'app' => $a->name, 'opd' => $a->opd_name,
            ])->all();
        }

        return $out;
    }

    /** Apakah id katalog termasuk sumber itu (pemeriksaan server). */
    public static function allows(string $source, int $id, ?Opd $opd): bool
    {
        return collect(self::lists([$source], $opd)[$source] ?? [])->contains('id', $id);
    }
}
