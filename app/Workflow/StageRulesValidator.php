<?php

namespace App\Workflow;

use App\Models\Package;

/**
 * Pemeriksaan aturan Tahap B2 sebelum terbit: penutupan fase, tahap opsional yang mengikuti isian, masukan paket
 * yang punya penghasil, dan pengaturan titik tunggu. Cermin: resources/js/lib/stage-rules-validate.ts.
 */
class StageRulesValidator
{
    public function validate(array $definition): array
    {
        $def = new Definition($definition);
        $issues = [];
        $toggles = []; // "kartu.isian" => indeks fase
        $packageAt = []; // kode paket => indeks fase pertama yang memakainya
        foreach ($def->phases() as $i => $p) {
            foreach (array_merge($p['stages'] ?? [], $p['gap_stages'] ?? []) as $s) {
                $packageAt[$s['package'] ?? ''] ??= $i;
            }
        }
        $inputs = Package::whereIn('code', array_keys($packageAt))->pluck('inputs', 'code');

        foreach ($def->phases() as $i => $p) {
            $name = $p['name'] ?? $p['key'];
            if (! in_array($p['closing'] ?? 'verification', ['verification', 'team'], true)) {
                $issues[] = ['phase' => $p['key'], 'message' => "Cara menutup bagian {$name} tidak dikenal."];
            }
            foreach (['remind_days', 'deadline_days'] as $k) {
                if (isset($p['wait'][$k]) && (! is_int($p['wait'][$k]) || $p['wait'][$k] < 0)) {
                    $issues[] = ['phase' => $p['key'], 'message' => "Pengaturan titik tunggu bagian {$name} harus berupa jumlah hari."];
                }
            }
            foreach ($p['service_cards'] ?? [] as $c) {
                foreach ($c['components'] ?? [] as $comp) {
                    if (($comp['type'] ?? '') === 'toggle') {
                        $toggles[$c['key'].'.'.$comp['key']] = $i;
                    }
                }
            }
            foreach (array_merge($p['stages'] ?? [], $p['gap_stages'] ?? []) as $s) {
                $label = $s['name'] ?? $s['key'];
                if (! empty($s['optional_field'])) {
                    if (empty($s['optional'])) {
                        $issues[] = ['stage' => $s['key'], 'message' => "Langkah \"{$label}\" mengikuti isian OPD, jadi harus opsional."];
                    } elseif (! isset($toggles[$s['optional_field']])) {
                        $issues[] = ['stage' => $s['key'], 'message' => "Langkah \"{$label}\" mengikuti isian ya/tidak yang tidak ada di formulir OPD bagian ini atau sebelumnya."];
                    }
                }
                foreach (array_key_exists('reads', $s) ? [] : ($inputs[$s['package'] ?? ''] ?? []) as $ref) {
                    $code = explode(':', $ref, 2)[0];
                    if (! isset($packageAt[$code]) || $packageAt[$code] > $i) {
                        $issues[] = ['level' => 'warning', 'stage' => $s['key'],
                            'message' => "Langkah \"{$label}\" membutuhkan keluaran {$ref}, tetapi tidak ada langkah sebelumnya yang menghasilkannya."];
                    }
                }
            }
        }

        return $issues;
    }
}
