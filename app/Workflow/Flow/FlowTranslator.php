<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use App\Workflow\DefinitionValidator;

/**
 * Pintu masuk penyusun baru: dari definition.flow menghasilkan definisi mesin lengkap, daftar masalah (bentuk yang
 * sama dengan DefinitionValidator, ditambah "node"), status can_test (validasi bertingkat docs/09 poin 5),
 * dan keterangan per kotak untuk panel (termasuk peran kotak Verifikasi dan kotak OPD berganti fase/minta data).
 */
final class FlowTranslator
{
    public static function isFlow(?array $definition): bool
    {
        return is_array($definition['flow'] ?? null);
    }

    /** Draf layanan baru: Tim Verifikasi sudah terpasang di awal dan di akhir (docs/28 R2); admin mengisi tim di antaranya. */
    public static function blank(): array
    {
        return ['verification_mode' => 'manual', 'phases' => [], 'flow' => ['front_forms' => true, 'teams' => ['@verif'], 'nodes' => [
            ['id' => 'start', 'kind' => 'start', 'x' => 0, 'y' => 160], ['id' => 'v1', 'kind' => 'verif', 'x' => 250, 'y' => 160],
            ['id' => 'v2', 'kind' => 'verif', 'x' => 900, 'y' => 160], ['id' => 'end', 'kind' => 'end', 'x' => 1150, 'y' => 160],
        ], 'edges' => [['from' => 'start', 'to' => 'v1'], ['from' => 'v2', 'to' => 'end']]]];
    }

    /** @return array{definition: array, issues: list<array>, analysis: ?array, can_test?: bool} */
    public static function run(array $definition): array
    {
        if (! self::isFlow($definition)) {
            $issues = (new DefinitionValidator)->validate($definition);

            return ['definition' => $definition, 'issues' => $issues, 'analysis' => null, 'can_test' => ! empty($definition['phases']) && ! DefinitionValidator::errors($issues)];
        }
        $flow = FlowUpgrade::run($definition);
        $graph = new FlowGraph($flow);
        $packages = Package::with('team', 'items', 'cards')->whereIn('code', array_filter(array_column($graph->nodes, 'package')))->get()->keyBy('code');
        $compiled = ['verification_mode' => empty($flow['emergency']) ? 'manual' : 'auto', 'phases' => (new FlowCompiler($graph, $packages, ! empty($flow['emergency'])))->phases(), 'flow' => $flow];

        $ruleIssues = [...RequestMatch::check($graph, $packages, $flow), ...FlowRules::check($graph, $packages, $flow), ...FlowContentWarnings::check($graph, $packages, ! empty($flow['emergency']))];
        $issues = [...$graph->errors, ...$ruleIssues];
        if (! DefinitionValidator::errors($issues)) {
            $defIssues = array_map(fn ($i) => $i + FlowRules::locate($graph, $i), (new DefinitionValidator)->validate($compiled));
            $issues = [...$issues, ...$defIssues];
        }

        $canTest = ! $graph->errors && ! empty($compiled['phases']);

        return ['definition' => $compiled, 'issues' => $issues, 'analysis' => self::analysis($graph), 'can_test' => $canTest];
    }

    private static function analysis(FlowGraph $graph): array
    {
        return [
            'roles' => (object) $graph->verifRoles,
            'opd_roles' => (object) $graph->opdRoles,
            'segments' => array_map(fn ($s) => ['source' => $s['source'], 'close' => $s['close'], 'teams' => $s['teams'], 'opds' => $s['opds'], 'check' => $s['check'], 'checked' => $s['check'] !== null], $graph->segments),
        ];
    }
}
