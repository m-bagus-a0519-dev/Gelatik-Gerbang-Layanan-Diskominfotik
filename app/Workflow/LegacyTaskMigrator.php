<?php

namespace App\Workflow;

use App\Models\Package;
use App\Support\CatalogOptions;
use App\Workflow\Flow\Label;
use Illuminate\Support\Str;

/**
 * Migrasi bertahap model lama ke model tunggal Kebutuhan + Hasil kerja (docs/09 poin 8a & 8b):
 * - Item paket → kebutuhan jenis "catalog" (pilihan dari katalog, keputusan per butir tetap lewat DecideItem).
 * - Kartu paket submission/stage_start → kebutuhan dengan petunjuk waktu (submission / stage_start).
 * - Kartu paket complete → hasil kerja untuk OPD (official = true).
 * - Kartu paket manual → ditangani tombol bawaan "Minta data ke OPD" (tidak perlu dimigrasikan).
 * Idempoten dan tidak pernah menyentuh package_snapshot versi layanan terbit.
 */
final class LegacyTaskMigrator
{
    /** @return array{items: int, cards: int, outputs: int} */
    public static function migratePackage(Package $package): array
    {
        $package->loadMissing(['items', 'cards']);
        $needs = array_values(TeamTaskRules::needsOf($package));
        $outputs = array_values($package->outputs ?? []);
        $needKeys = array_column($needs, 'key');
        $needLabels = array_map(fn ($n) => Label::norm($n['label'] ?? ''), $needs);
        $linkedItems = array_filter(array_column($needs, 'legacy_item_id'));

        $addedItems = 0;
        $addedCards = 0;
        $addedOutputs = 0;

        // 8a. Item paket → kebutuhan jenis "catalog"
        foreach ($package->items as $item) {
            $norm = Label::norm($item->name);
            if (in_array($item->id, $linkedItems, true) || in_array($norm, $needLabels, true)) {
                continue;
            }
            $key = self::uniqueKey($needKeys, $item->name, 'katalog');
            $needKeys[] = $key;
            $needLabels[] = $norm;
            $linkedItems[] = $item->id;
            $needs[] = [
                'key' => $key,
                'label' => $item->name,
                'kind' => 'catalog',
                'catalog_source' => $item->catalog_source ?: CatalogOptions::DEFAULT,
                'when' => 'submission',
                'legacy_item_id' => $item->id,
            ];
            $addedItems++;
        }

        // 8b. Kartu paket → kebutuhan (submission/stage_start) atau hasil kerja untuk OPD (complete)
        $outputKeys = array_column($outputs, 'key');
        $outputLabels = array_map(fn ($o) => Label::norm($o['label'] ?? ''), $outputs);

        foreach ($package->cards as $card) {
            if (in_array($card->show_when, ['submission', 'stage_start'], true)) {
                foreach ($card->components ?? [] as $comp) {
                    if (ComponentRules::isDisplay($comp)) {
                        continue;
                    }
                    $label = trim((string) ($comp['label'] ?? ''));
                    $norm = Label::norm($label);
                    if ($norm === '' || in_array($norm, $needLabels, true)) {
                        continue;
                    }
                    $key = self::uniqueKey($needKeys, $label, 'butuh');
                    $needKeys[] = $key;
                    $needLabels[] = $norm;
                    $needs[] = [
                        'key' => $key,
                        'label' => $label,
                        'kind' => 'data',
                        'when' => $card->show_when,
                    ];
                    $addedCards++;
                }
            } elseif ($card->show_when === 'complete') {
                $label = trim((string) $card->title);
                $norm = Label::norm($label);
                if ($norm !== '' && ! in_array($norm, $outputLabels, true)) {
                    $key = self::uniqueKey($outputKeys, $label, 'hasil');
                    $outputKeys[] = $key;
                    $outputLabels[] = $norm;
                    $outputs[] = ['key' => $key, 'label' => $label, 'required' => false, 'official' => true];
                    $addedOutputs++;
                }
            }
        }

        if ($addedItems || $addedCards || $addedOutputs) {
            $package->update([
                'needs' => $needs,
                'outputs' => $outputs,
                'inputs' => TeamTaskRules::inputsFrom($needs),
            ]);
        }

        // Tulisan tugas (docs/28 R0) diisi dari daftar kebutuhan yang baru disalin, hanya bila tim belum menulisnya. Yang sudah dikosongkan
        // tidak diisi lagi. Tim Verifikasi tidak punya daftar umum: yang diperiksa dipilih per layanan (docs/28 N4).
        if (($addedItems || $addedCards) && ! $package->team->isVerification() && $package->request_detail === null && $package->requirements === null && ($texts = array_filter(TeamTaskRules::textsFrom($needs)))) {
            $package->update($texts);
        }

        return ['items' => $addedItems, 'cards' => $addedCards, 'outputs' => $addedOutputs];
    }

    /** @return array{packages: int, items: int, cards: int, outputs: int} */
    public static function migrateAll(): array
    {
        $total = ['packages' => 0, 'items' => 0, 'cards' => 0, 'outputs' => 0];
        foreach (Package::with(['items', 'cards'])->get() as $pkg) {
            $r = self::migratePackage($pkg);
            if ($r['items'] || $r['cards'] || $r['outputs']) {
                $total['packages']++;
                $total['items'] += $r['items'];
                $total['cards'] += $r['cards'];
                $total['outputs'] += $r['outputs'];
            }
        }

        return $total;
    }

    private static function uniqueKey(array $taken, string $label, string $fallback): string
    {
        $base = Str::limit(Str::slug($label, '_'), 40, '') ?: $fallback;
        $k = $base;
        for ($n = 2; in_array($k, $taken, true); $n++) {
            $k = "{$base}_{$n}";
        }

        return $k;
    }
}
