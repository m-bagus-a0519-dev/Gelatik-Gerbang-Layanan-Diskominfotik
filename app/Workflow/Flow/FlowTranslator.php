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
        $flow = $definition['flow'];
        $graph = new FlowGraph($flow);
        $packages = Package::with('team', 'items', 'cards')->whereIn('code', array_filter(array_column($graph->nodes, 'package')))->get()->keyBy('code');
        $needs = new FlowNeeds($graph, $packages);
        $compiled = ['verification_mode' => empty($flow['emergency']) ? 'manual' : 'auto', 'phases' => (new FlowCompiler($graph, $needs, $packages))->phases(), 'flow' => $flow];

        $ruleIssues = FlowRules::check($graph, $needs, $packages, $flow);
        $issues = [...$graph->errors, ...$ruleIssues];
        if (! DefinitionValidator::errors($issues)) {
            $defIssues = array_map(fn ($i) => $i + FlowRules::locate($graph, $i), (new DefinitionValidator)->validate($compiled));
            $issues = [...$issues, ...$defIssues];
        }

        $canTest = ! $graph->errors && ! empty($compiled['phases']);

        return ['definition' => $compiled, 'issues' => $issues, 'analysis' => self::analysis($graph, $needs), 'can_test' => $canTest];
    }

    private static function analysis(FlowGraph $graph, FlowNeeds $needs): array
    {
        return [
            'roles' => (object) $graph->verifRoles,
            'opd_roles' => (object) $graph->opdRoles,
            'materials' => (object) $needs->materials,
            'unasked' => (object) $needs->unasked,
            'segments' => array_map(fn ($s) => ['source' => $s['source'], 'close' => $s['close'], 'teams' => $s['teams'], 'opds' => $s['opds'], 'checked' => $s['check'] !== null], $graph->segments),
        ];
    }
}
