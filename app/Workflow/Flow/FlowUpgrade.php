<?php

namespace App\Workflow\Flow;

use App\Models\Card;
use App\Models\Package;
use App\Workflow\ComponentRules;
use App\Workflow\ServiceCards;

/**
 * Menyesuaikan gambar alur lama ke aturan sekarang saat draf dibuka, diperiksa, atau diterbitkan (docs/28 R0 dan R10).
 * Setiap perubahan dicatat di flow.notes untuk admin website. Versi terbit tidak disimpan ulang, jadi tidak berubah.
 */
final class FlowUpgrade
{
    public static function run(array $definition): array
    {
        $flow = self::manyPhases(self::laterForms($definition['flow']), count($definition['phases'] ?? []));

        return empty($flow['front_forms']) ? self::taskForms($flow) : $flow;
    }

    /** "Tanya saat tim mulai" pindah ke formulir kotak OPD yang sama. */
    private static function laterForms(array $flow): array
    {
        foreach ($flow['nodes'] ?? [] as $i => $node) {
            if (! is_array($node) || ! array_key_exists('later', $node)) {
                continue;
            }
            unset($flow['nodes'][$i]['later']);
            $labels = self::append($flow['nodes'][$i], $node['later']['components'] ?? []);
            $flow = self::note($flow, $node, 'Dulu ditanyakan saat tim mulai, sekarang ada di formulir OPD: ', $labels);
        }

        return $flow;
    }

    /**
     * Dulu setiap kotak OPD yang dilewati semua jalur otomatis berganti fase. Yang didahului Tim Verifikasi tetap berganti
     * fase lewat pilihan "Kirim hasil dulu, lalu mulai bagian baru"; yang lain sekarang hanya meminta data.
     */
    private static function manyPhases(array $flow, int $phases): array
    {
        if ($phases < 2 || array_filter(array_column($flow['nodes'] ?? [], 'new_phase'))) {
            return $flow;
        }
        $graph = new FlowGraph($flow);
        foreach ($flow['nodes'] as $i => $node) {
            if (! in_array((string) ($node['id'] ?? ''), $graph->trunkOpds, true)) {
                continue;
            }
            $before = $graph->prevOf((string) $node['id']);
            if (! empty($node['auto']) || (count($before) === 1 && $graph->kind($before[0]) === 'verif')) {
                $flow['nodes'][$i]['new_phase'] = true;
            } else {
                $name = trim($node['title'] ?? '') ?: 'OPD melanjutkan';
                $flow['notes'][] = ['node' => (string) $node['id'], 'text' => "Kotak OPD \"{$name}\" dulu mengirim hasil di tengah lalu berganti fase. Sekarang kotak itu hanya meminta data ke OPD."];
            }
        }

        return $flow;
    }

    /** Formulir tugas "saat langkah mulai" (mis. Data PSE) pindah ke formulir kotak OPD yang membuka bagian itu. */
    private static function taskForms(array $flow): array
    {
        $flow['front_forms'] = true;
        $graph = new FlowGraph($flow);
        $packages = Package::with(['cards' => fn ($q) => $q->orderBy('position')])
            ->whereIn('code', array_filter(array_column($graph->nodes, 'package')))->get()->keyBy('code');
        $at = array_flip(array_map(fn ($n) => (string) ($n['id'] ?? ''), $flow['nodes'] ?? []));
        $moved = [];
        foreach ($graph->ofKind('team', 'verif') as $id) {
            $target = self::formBox($graph, $id);
            $node = $graph->nodes[$id];
            foreach ($target === null ? [] : $packages->get($node['package'] ?? '')?->cards ?? [] as $card) {
                if ($card->kind !== 'request' || $card->show_when !== 'stage_start') {
                    continue;
                }
                $labels = self::appendCard($flow, $at[$target], $card, $node, $graph->teamCode($id), self::fieldsBefore($flow, $graph, $target));
                $moved[$target] = [...$moved[$target] ?? [], ...$labels];
            }
        }
        foreach ($moved as $target => $labels) {
            $flow = self::note($flow, $graph->nodes[$target], 'Dulu muncul sendiri saat tim mulai, sekarang ada di formulir OPD: ', $labels);
        }

        return $flow;
    }

    /** Kotak OPD berformulir yang membuka bagian tempat langkah ini berada; kotak "langsung lanjut" tidak punya formulir. */
    private static function formBox(FlowGraph $graph, string $id): ?string
    {
        for ($i = $graph->segmentOf($id) ?? 0; $i > 0; $i--) {
            $source = $graph->segments[$i]['source'];
            if (empty($graph->nodes[$source]['auto'])) {
                return $source;
            }
        }

        return $graph->ofKind('start')[0] ?? null;
    }

    /** Isian baku yang sudah ditanyakan di kotak ini atau kotak pembuka sebelumnya: [isian baku => kunci bila di kotak ini]. */
    private static function fieldsBefore(array $flow, FlowGraph $graph, string $target): array
    {
        $out = [];
        $nodes = array_column($flow['nodes'], null, 'id');
        foreach ($graph->segments ?: [['source' => $target]] as $s) {
            foreach ($nodes[$s['source']]['form']['components'] ?? [] as $c) {
                if (! empty($c['field'])) {
                    $out[$c['field']] = $s['source'] === $target ? $c['key'] : null;
                }
            }
            if ($s['source'] === $target) {
                break;
            }
        }

        return $out;
    }

    /** @return list<string> label isian yang dipindahkan */
    private static function appendCard(array &$flow, int $at, Card $card, array $node, string $team, array $known): array
    {
        $comps = $card->components ?? [];
        if (ServiceCards::covers(array_keys($known), $comps)) {
            return [];
        }
        $names = $add = [];
        foreach ($comps as $c) {
            if (! empty($c['field']) && array_key_exists($c['field'], $known)) {
                $names[$c['key']] = $known[$c['field']];

                continue;
            }
            // Langkah opsional bisa saja tidak dijalankan, jadi isiannya tidak boleh menahan pengajuan.
            $add[] = (empty($node['optional']) ? [] : ['required' => false]) + $c + (ComponentRules::isDisplay($c) ? [] : ['recipients' => [$team]]);
        }
        if (! array_filter($add, fn ($c) => ! ComponentRules::isDisplay($c))) {
            return [];
        }

        return self::append($flow['nodes'][$at], [['key' => 'judul_formulir', 'type' => 'heading', 'label' => $card->title], ...$add], $names);
    }

    /**
     * Tambahkan isian di bawah formulir satu kotak OPD dengan kunci yang belum terpakai.
     *
     * @param  array<string, ?string>  $names  isian yang tidak ikut ditambahkan => kunci padanannya di formulir ini
     * @return list<string> label isian yang ditambahkan
     */
    private static function append(array &$node, array $components, array $names = []): array
    {
        if (! $components) {
            return [];
        }
        $form = $node['form'] ?? [];
        $form['components'] = array_values($form['components'] ?? []);
        $taken = array_column($form['components'], 'key');
        foreach ($components as $c) {
            $base = substr((string) ($c['key'] ?? 'isian'), 0, 56);
            for ($key = $base, $n = 2; in_array($key, $taken, true); $n++) {
                $key = "{$base}_{$n}";
            }
            $taken[] = $names[$c['key'] ?? 'isian'] = $key;
        }
        $labels = [];
        foreach ($components as $c) {
            $c['key'] = $names[$c['key'] ?? 'isian'];
            if (isset($c['show_if']['key']) && array_key_exists($c['show_if']['key'], $names)) {
                $c['show_if']['key'] = $names[$c['show_if']['key']];
                if ($c['show_if']['key'] === null) {
                    unset($c['show_if']);
                }
            }
            $form['components'][] = $c;
            if (! ComponentRules::isDisplay($c)) {
                $labels[] = $c['label'] ?? '';
            }
        }
        $node['form'] = $form;

        return array_values(array_filter($labels));
    }

    private static function note(array $flow, array $node, string $text, array $labels): array
    {
        if ($labels) {
            $flow['notes'][] = ['node' => (string) ($node['id'] ?? ''), 'text' => mb_strimwidth($text.implode(', ', array_unique($labels)).'.', 0, 480, '…')];
        }

        return $flow;
    }
}
