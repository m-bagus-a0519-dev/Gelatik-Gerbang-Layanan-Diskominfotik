<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use Illuminate\Support\Collection;

/**
 * Pemeriksaan isi kotak pada gambar alur (tugas, kebutuhan, opsional, rahasia). Bentuk gambarnya diperiksa FlowGraph.
 * Sesuai docs/09: langkah opsional tidak wajib Tim Verifikasi; kebutuhan belum ditanyakan cukup peringatan (warning);
 * kotak Tim Verifikasi di tengah wajib memilih Tugas tim miliknya.
 */
final class FlowRules
{
    /** @param Collection<string, Package> $packages */
    public static function check(FlowGraph $graph, FlowNeeds $needs, Collection $packages, array $flow = []): array
    {
        $issues = [];
        foreach (array_keys($graph->nodes) as $id) {
            if (! $graph->isTeamStage((string) $id)) {
                continue;
            }
            $node = $graph->nodes[$id];
            $teamCode = $graph->teamCode((string) $id);
            $pkg = $packages->get($node['package'] ?? '');
            if (! $pkg || $pkg->team?->code !== $teamCode) {
                $who = trim((string) ($node['name'] ?? '')) ?: ($graph->kind((string) $id) === 'verif' ? 'Tim Verifikasi' : ($teamCode ?: (string) $id));
                $issues[] = ['node' => (string) $id, 'stage' => (string) $id, 'message' => "Kotak tim \"{$who}\" belum dipilih tugasnya."];

                continue;
            }
            if (! empty($node['optional']) && trim((string) ($node['optional_hint'] ?? '')) === '') {
                $issues[] = ['node' => (string) $id, 'stage' => (string) $id, 'message' => "\"{$pkg->name}\" opsional: isi keterangan kapan langkah ini dipilih atau dilewati."];
            }
        }
        foreach ($needs->unasked as $opd => $list) {
            foreach ($list as $n) {
                $issues[] = [
                    'node' => (string) $opd,
                    'level' => 'warning',
                    'message' => "\"{$n['label']}\" dibutuhkan tim dan belum ada di formulir OPD — akan ditanyakan otomatis saat tim mulai.",
                ];
            }
        }
        if (! empty($flow['emergency'])) {
            foreach (array_filter(array_column($graph->segments, 'check')) as $id) {
                $issues[] = ['node' => (string) $id, 'level' => 'warning', 'message' => 'Layanan darurat: pemeriksaan berkas di awal dilewati, tim langsung bekerja.'];
            }
        }
        foreach ($graph->ofKind('opd') as $id) {
            if (empty($graph->nodes[$id]['auto'])) {
                continue;
            }
            if (($graph->opdRoles[$id] ?? null) === 'branch') {
                $issues[] = ['node' => $id, 'message' => 'Lanjut otomatis hanya bisa untuk kotak OPD yang menjeda seluruh alur. Hapus kotak ini atau matikan pilihannya.'];
            } elseif (! empty($graph->nodes[$id]['form']['components'])) {
                $issues[] = ['node' => $id, 'level' => 'warning', 'message' => 'Kotak ini lanjut otomatis, jadi formulirnya tidak ditampilkan ke OPD.'];
            }
        }
        foreach ($graph->ofKind('start', 'opd') as $id) {
            foreach (['form', 'later'] as $where) {
                foreach ($graph->nodes[$id][$where]['components'] ?? [] as $c) {
                    if (! empty($c['secret']) && empty($c['recipients'])) {
                        $issues[] = ['node' => $id, 'message' => "Isian rahasia \"{$c['label']}\": pilih tim yang boleh membaca."];
                    }
                }
            }
        }

        return $issues;
    }

    /** Kotak tempat masalah dari DefinitionValidator berada, agar bisa diklik di penyusun. */
    public static function locate(FlowGraph $graph, array $issue): array
    {
        if (isset($issue['stage'], $graph->nodes[$issue['stage']])) {
            return ['node' => $issue['stage']];
        }
        if (isset($issue['phase'])) {
            $i = (int) substr((string) $issue['phase'], 1) - 1;

            return isset($graph->segments[$i]) ? ['node' => $graph->segments[$i]['source']] : [];
        }

        return [];
    }
}
