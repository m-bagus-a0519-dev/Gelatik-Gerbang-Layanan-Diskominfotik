<?php

namespace App\Support;

use App\Models\Package;
use App\Models\Service;
use App\Workflow\Definition;

/** Layanan aktif yang memakai satu tugas tim: langkahnya, bagiannya, dan hasil kerja yang terbaca OPD (baca-saja di editor tugas tim). */
final class TaskUsage
{
    /** @return list<array{service: string, stage: string, phase: string, to_opd: list<string>}> */
    public static function for(Package $package): array
    {
        $toOpd = collect($package->outputs ?? [])->filter(fn ($o) => ! empty($o['official']))->pluck('label')->values()->all();
        $out = [];
        foreach (Service::with('activeVersion')->whereNotNull('active_version_id')->orderBy('name')->get() as $svc) {
            $def = Definition::of($svc->activeVersion);
            foreach ($def->stagesWithPackage($package->code) as $stage) {
                $out[] = ['service' => $svc->name, 'stage' => $stage['name'], 'phase' => $def->phase($stage['phase'])['name'] ?? '', 'to_opd' => $toOpd];
            }
        }

        return $out;
    }
}
