<?php

namespace App\Support;

use App\Models\Package;
use App\Models\Service;
use App\Workflow\Definition;
use App\Workflow\Flow\Label;

/**
 * Sumber tiap kebutuhan tugas tim di tiap layanan aktif yang memakainya (baca-saja di editor tugas tim).
 * Aturan "data mengikuti garis": ada tim sebelumnya di jalur yang hasil kerjanya bernama sama → dari tim itu;
 * tidak ada → ditanyakan ke OPD; kebutuhan yang dipilih dari hasil kerja tim lain tetapi tidak ada penghasil di jalur → bermasalah.
 */
final class TaskUsage
{
    /** @return list<array{service: string, stage: string, phase: string, sources: array<string, array>, to_opd: list<string>}> */
    public static function for(Package $package, array $needs): array
    {
        $packages = Package::with('team')->get()->keyBy('code');
        $out = [];
        foreach (Service::with('activeVersion')->whereNotNull('active_version_id')->orderBy('name')->get() as $svc) {
            $def = Definition::of($svc->activeVersion);
            foreach ($def->stagesWithPackage($package->code) as $stage) {
                $before = self::before($def, $stage);
                $index = [];
                foreach ($before as $b) {
                    $pk = $packages[$b['package'] ?? ''] ?? null;
                    foreach ($pk?->outputs ?? [] as $o) {
                        $index[Label::norm($o['label'])] ??= ['team' => $pk->team->name, 'stage' => $b['name']];
                    }
                }
                $sources = [];
                foreach ($needs as $n) {
                    $hit = $index[Label::norm($n['label'])] ?? null;
                    // Penyusun alur: kebutuhan yang dipilih dari tim lain tetapi ditanyakan di formulir OPD tidak bermasalah.
                    $asked = empty($n['from']) || in_array(Label::norm($n['label']), self::asked($def), true);
                    $sources[$n['key']] = $hit ? ['kind' => 'tim'] + $hit : ['kind' => $asked ? 'opd' : 'hilang'];
                }
                $out[] = ['service' => $svc->name, 'stage' => $stage['name'], 'phase' => $def->phase($stage['phase'])['name'] ?? '', 'sources' => $sources,
                    'to_opd' => collect($package->outputs ?? [])->filter(fn ($o) => ! empty($o['official']))->pluck('label')->values()->all()];
            }
        }

        return $out;
    }

    /** Kebutuhan yang ditanyakan ke OPD di layanan ini (kartu layanan dan formulir susulan). */
    private static function asked(Definition $def): array
    {
        $cards = [...$def->serviceCards(), ...array_filter(array_column($def->allTeamStages(), 'start_card'))];

        // Hanya isian yang dibuat dari kebutuhan (penanda "need"), jadi layanan lama tidak berubah.
        return collect($cards)->flatMap(fn ($c) => $c['components'] ?? [])->pluck('need')->filter()->map(fn ($n) => Label::norm($n))->all();
    }

    /** Tahap tim yang pasti berjalan sebelum tahap ini: semua tahap fase terdahulu dan tahap di jalur "after" fase sendiri. */
    private static function before(Definition $def, array $stage): array
    {
        $out = [];
        foreach ($def->phases() as $p) {
            if ($p['key'] === $stage['phase']) {
                $own = collect($p['stages'] ?? [])->keyBy('key');
                $todo = $stage['gap'] ?? false ? $own->keys()->all() : (array) ($stage['after'] ?? []);
                $seen = [];
                while ($todo) {
                    $k = array_pop($todo);
                    if (isset($seen[$k]) || ! $own->has($k)) {
                        continue;
                    }
                    $seen[$k] = true;
                    $out[] = $own[$k];
                    array_push($todo, ...(array) ($own[$k]['after'] ?? []));
                }
                break;
            }
            array_push($out, ...($p['stages'] ?? []));
        }

        return $out;
    }
}
