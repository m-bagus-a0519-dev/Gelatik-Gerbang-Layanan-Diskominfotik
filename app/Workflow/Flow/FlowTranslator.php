<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use App\Workflow\DefinitionValidator;

/**
 * Pintu masuk penyusun baru: dari definition.flow menghasilkan definisi mesin lengkap, daftar masalah (bentuk yang
 * sama dengan DefinitionValidator, ditambah "node"), status can_test (validasi bertingkat docs/09 poin 5),
 * dan keterangan per kotak untuk panel (termasuk peran kotak Verifikasi dan kotak OPD gerbang/cabang).
 */
final class FlowTranslator
{
    public static function isFlow(?array $definition): bool
    {
        return is_array($definition['flow'] ?? null);
    }

    /** Draf layanan baru: hanya kotak awal dan akhir, belum ada garis. Tim Verifikasi selalu tersedia di daftar. */
    public static function blank(): array
    {
        return ['verification_mode' => 'manual', 'phases' => [], 'flow' => ['teams' => ['@verif'], 'nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 160], ['id' => 'end', 'kind' => 'end', 'x' => 720, 'y' => 160],
        ], 'edges' => []]];
    }

    /** @return array{definition: array, issues: list<array>, analysis: ?array, can_test?: bool} */
    public static function run(array $definition): array
    {
        if (! self::isFlow($definition)) {
            $issues = (new DefinitionValidator)->validate($definition);

            return ['definition' => $definition, 'issues' => $issues, 'analysis' => null, 'can_test' => ! empty($definition['phases']) && ! DefinitionValidator::errors($issues)];
        }
        $flow = self::askUpFront($definition['flow']);
        $graph = new FlowGraph($flow);
        $packages = Package::with('team', 'items', 'cards')->whereIn('code', array_filter(array_column($graph->nodes, 'package')))->get()->keyBy('code');
        $compiled = ['verification_mode' => empty($flow['emergency']) ? 'manual' : 'auto', 'phases' => (new FlowCompiler($graph, $packages))->phases(), 'flow' => $flow];

        $ruleIssues = FlowRules::check($graph, $packages, $flow);
        $issues = [...$graph->errors, ...$ruleIssues];
        if (! DefinitionValidator::errors($issues)) {
            $defIssues = array_map(fn ($i) => $i + FlowRules::locate($graph, $i), (new DefinitionValidator)->validate($compiled));
            $issues = [...$issues, ...$defIssues];
        }

        $canTest = ! $graph->errors && ! empty($compiled['phases']);

        return ['definition' => $compiled, 'issues' => $issues, 'analysis' => self::analysis($graph), 'can_test' => $canTest];
    }

    /**
     * "Tanya saat tim mulai" sudah dihapus (docs/28 R0): pertanyaannya pindah ke formulir kotak OPD yang sama dan dicatat
     * untuk admin website. Versi terbit tidak diterjemahkan ulang, jadi formulir susulannya tetap berjalan.
     */
    private static function askUpFront(array $flow): array
    {
        foreach ($flow['nodes'] ?? [] as $i => $node) {
            if (! is_array($node) || ! array_key_exists('later', $node)) {
                continue;
            }
            $form = $node['form'] ?? [];
            $form['components'] = array_values($form['components'] ?? []);
            $taken = array_column($form['components'], 'key');
            $moved = [];
            foreach ($node['later']['components'] ?? [] as $c) {
                $base = $c['key'] ?? 'isian';
                for ($n = 2; in_array($c['key'] ?? '', $taken, true); $n++) {
                    $c['key'] = "{$base}_{$n}";
                }
                $taken[] = $c['key'] ?? $base;
                $moved[] = $c['label'] ?? '';
                $form['components'][] = $c;
            }
            unset($flow['nodes'][$i]['later']);
            if ($moved) {
                $flow['nodes'][$i]['form'] = $form;
                $flow['notes'][] = ['node' => (string) ($node['id'] ?? ''), 'text' => mb_strimwidth('Dulu ditanyakan saat tim mulai, sekarang ada di formulir OPD: '.implode(', ', array_filter($moved)).'.', 0, 480, '…')];
            }
        }

        return $flow;
    }

    private static function analysis(FlowGraph $graph): array
    {
        return [
            'roles' => (object) $graph->verifRoles,
            'opd_roles' => (object) $graph->opdRoles,
            'segments' => array_map(fn ($s) => ['source' => $s['source'], 'close' => $s['close'], 'teams' => $s['teams'], 'opds' => $s['opds'], 'checked' => $s['check'] !== null], $graph->segments),
        ];
    }
}
