<?php

namespace App\Workflow;

use App\Models\Package;
use App\Models\Team;

/**
 * Pemeriksaan sebelum layanan dinas diterbitkan (aturan bisnis AB-12).
 * Hasil: daftar masalah [{stage?, phase?, card?, level?, message}]. Tanpa masalah berlevel error = boleh terbit.
 * Aturan yang sama juga dihitung di frontend (resources/js/lib/flow.ts) untuk umpan balik langsung.
 */
class DefinitionValidator
{
    public function validate(array $definition): array
    {
        $issues = [];
        $phases = $definition['phases'] ?? [];
        if (! $phases) {
            return [['message' => 'Layanan belum punya bagian.']];
        }
        if (! in_array($definition['verification_mode'] ?? 'manual', ['manual', 'auto'], true)) {
            $issues[] = ['message' => 'Mode verifikasi tidak dikenal.'];
        }

        $teams = Team::withCount('workers')->get()->keyBy('code');
        $packages = Package::all()->keyBy('code');
        $seen = [];
        $phaseKeys = [];

        foreach ($phases as $i => $phase) {
            $pk = $phase['key'] ?? null;
            if (! $pk || in_array($pk, $phaseKeys, true)) {
                $issues[] = ['phase' => $pk, 'message' => 'Setiap bagian perlu kunci unik.'];

                continue;
            }
            $phaseKeys[] = $pk;
            $name = $phase['name'] ?? $pk;
            $opened = $phase['opened_by'] ?? null;
            if ($i === 0 && $opened !== 'submission') {
                $issues[] = ['phase' => $pk, 'message' => "Bagian pertama ({$name}) harus dibuka oleh pengajuan."];
            }
            if ($i > 0 && ! in_array($opened, ['opd', 'auto'], true)) {
                $issues[] = ['phase' => $pk, 'message' => "Bagian {$name} perlu cara dibuka: oleh OPD atau otomatis."];
            }
            if ($opened === 'opd' && empty($phase['opening_card']['title'])) {
                $issues[] = ['phase' => $pk, 'message' => "Bagian {$name} dibuka OPD, tetapi ajakan ke OPD-nya belum diberi judul."];
            }

            $stages = $phase['stages'] ?? [];
            if (! $stages) {
                // C-2: fase tanpa tahap tim hanya berisi verifikasi dan konsolidasi; belum didukung sampai ada "penutupan oleh tim".
                $issues[] = ['phase' => $pk, 'message' => "Bagian {$name} belum punya langkah tim."];
            }
            $keys = [Definition::verKey($pk)];
            foreach (array_merge($stages, $phase['gap_stages'] ?? []) as $s) {
                $sk = $s['key'] ?? '';
                $label = $s['name'] ?? $sk;
                if ($sk === '' || isset($seen[$sk]) || str_contains($sk, '.')) {
                    $issues[] = ['phase' => $pk, 'stage' => $sk, 'message' => "Kunci langkah \"{$label}\" kosong, ganda, atau memakai titik."];

                    continue;
                }
                $seen[$sk] = true;
                if (($s['type'] ?? 'team') === 'opd') {
                    continue;
                }
                $team = $teams[$s['team'] ?? ''] ?? null;
                if (! $team) {
                    $issues[] = ['stage' => $sk, 'message' => "Langkah \"{$label}\" belum memilih tim."];
                } else {
                    $pkg = $packages[$s['package'] ?? ''] ?? null;
                    $parts = $pkg?->parts ?? [];
                    $hasWorkers = $team->workers_count > 0 || (
                        $parts && collect($parts)->every(fn ($part) => ($teams->firstWhere('id', $part['team_id'] ?? 0)?->workers_count ?? 0) > 0)
                    );
                    if (! $hasWorkers) {
                        $issues[] = ['stage' => $sk, 'message' => "{$team->name} belum punya anggota aktif. Tambahkan anggota di menu Akun pengguna atau pilih tim lain."];
                    }
                    if (! $pkg) {
                        $issues[] = ['stage' => $sk, 'message' => "Langkah \"{$label}\" belum memilih tugas tim."];
                    } elseif ($pkg->team_id !== $team->id) {
                        $issues[] = ['stage' => $sk, 'message' => "Tugas tim pada langkah \"{$label}\" bukan milik {$team->name}."];
                    }
                }
                if (! empty($s['optional']) && empty($s['optional_hint'])) {
                    $issues[] = ['stage' => $sk, 'message' => "Langkah opsional \"{$label}\" perlu penjelasan kapan dipilih."];
                }
            }
            foreach ($stages as $s) {
                $keys[] = $s['key'] ?? '';
            }

            // Garis "setelah" hanya boleh ke tahap di fase yang sama, dan tidak boleh melingkar.
            $graph = [];
            foreach ($stages as $s) {
                $sk = $s['key'] ?? '';
                $after = Definition::resolveAfter($pk, $s['after'] ?? null);
                foreach ($after as $a) {
                    if (! in_array($a, $keys, true)) {
                        $issues[] = ['stage' => $sk, 'message' => "Langkah \"".($s['name'] ?? $sk)."\" menunggu langkah yang tidak ada di bagian ini ({$a})."];
                    }
                }
                $graph[$sk] = $after;
            }
            if ($cycle = $this->findCycle($graph)) {
                $issues[] = ['phase' => $pk, 'stage' => $cycle, 'message' => "Ada garis melingkar di bagian {$name}."];
            }
        }

        return [...$issues, ...(new ServiceCardValidator)->validate($definition), ...(new StageRulesValidator)->validate($definition)];
    }

    /** Hanya masalah yang menahan terbit (peringatan dibuang). */
    public static function errors(array $issues): array
    {
        return array_values(array_filter($issues, fn ($i) => ($i['level'] ?? 'error') !== 'warning'));
    }

    private function findCycle(array $graph): ?string
    {
        $state = [];
        $visit = function ($n) use (&$visit, &$state, $graph) {
            if (($state[$n] ?? 0) === 1) {
                return $n;
            }
            if (($state[$n] ?? 0) === 2) {
                return null;
            }
            $state[$n] = 1;
            foreach ($graph[$n] ?? [] as $m) {
                if (isset($graph[$m]) && ($c = $visit($m))) {
                    return $c;
                }
            }
            $state[$n] = 2;

            return null;
        };
        foreach (array_keys($graph) as $n) {
            if ($c = $visit($n)) {
                return $c;
            }
        }

        return null;
    }
}
