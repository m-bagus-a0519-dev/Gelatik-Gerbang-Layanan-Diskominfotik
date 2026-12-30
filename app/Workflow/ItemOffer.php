<?php

namespace App\Workflow;

use App\Models\PackageItem;
use App\Models\RequestStage;
use App\Models\ServiceRequest;

/**
 * Item kebutuhan yang ditawarkan ke OPD di satu fase (Fitur baris 39). Admin website memilih item per fase lewat
 * phase.items (id item paket); item dikaitkan ke tahap pertama yang memakai paketnya, mulai dari fase itu.
 * Item dibaca dari salinan paket versi layanan (PackageSet). Definisi lama tanpa phase.items: fase pertama menawarkan semua item semua tahap, fase lain tidak menawarkan item.
 */
final class ItemOffer
{
    /** @return array<int, array{item: \App\Models\PackageItem, stage: array}> */
    public static function forPhase(Definition $def, array $phase): array
    {
        $pos = $def->phaseIndex($phase['key']);
        $stages = $def->allTeamStages();
        $set = $def->packages();
        $packages = collect(array_unique(array_filter(array_column($stages, 'package'))))
            ->mapWithKeys(fn ($code) => [$code => (object) ['items' => $set->items($code)]]);
        $out = [];

        if (! array_key_exists('items', $phase)) {
            if ($pos !== 0) {
                return [];
            }
            foreach ($stages as $st) {
                foreach ($packages[$st['package'] ?? '']?->items ?? [] as $item) {
                    $out[] = ['item' => $item, 'stage' => $st];
                }
            }

            return $out;
        }

        $byItem = [];
        foreach ($packages as $pkg) {
            foreach ($pkg->items as $item) {
                $byItem[$item->id] = $item;
            }
        }
        foreach (array_unique($phase['items'] ?? []) as $id) {
            $item = $byItem[$id] ?? null;
            if (! $item) {
                continue;
            }
            $candidates = array_filter($stages, fn ($s) => ($s['package'] ?? null) === $item->package->code);
            $later = array_filter($candidates, fn ($s) => $def->phaseIndex($s['phase']) >= $pos);
            $stage = reset($later) ?: reset($candidates);
            if ($stage) {
                $out[] = ['item' => $item, 'stage' => $stage];
            }
        }

        return $out;
    }

    /** @return list<string> pilihan yang ditawarkan ke OPD untuk tahap ini bila tidak satu pun dipilih; tahapnya tetap berjalan (docs/28 R8/R9) */
    public static function unchosen(ServiceRequest $r, RequestStage $s): array
    {
        if ($r->items->contains('stage_key', $s->stage_key)) {
            return [];
        }
        $def = Definition::of($r->version);
        $asked = array_filter($def->phases(), fn ($p) => ($p['opened_by'] ?? null) !== 'auto' && $def->phaseIndex($p['key']) <= $def->phaseIndex($s->phase_key));

        return collect($asked)->flatMap(fn ($p) => self::forPhase($def, $p))->where('stage.key', $s->stage_key)->pluck('item.name')->unique()->values()->all();
    }

    /** Item yang ditawarkan untuk pasangan item + tahap itu, atau null bila tidak termasuk tawaran fase (pemeriksaan server). */
    public static function find(Definition $def, array $phase, int $itemId, string $stageKey): ?PackageItem
    {
        foreach (self::forPhase($def, $phase) as $o) {
            if ($o['item']->id === $itemId && $o['stage']['key'] === $stageKey) {
                return $o['item'];
            }
        }

        return null;
    }
}
