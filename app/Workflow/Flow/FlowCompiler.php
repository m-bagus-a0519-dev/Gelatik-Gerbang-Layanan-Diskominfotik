<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use App\Workflow\ComponentRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Penerjemah gambar alur menjadi definisi mesin: bagian antar kotak OPD gerbang → fase, kotak tim & Verifikasi tengah → tahap tim,
 * kotak OPD cabang → tahap tipe "opd", garis → "after", formulir kotak OPD → kartu layanan dan kartu susulan.
 */
final class FlowCompiler
{
    /** @param Collection<string, Package> $packages menurut kode */
    public function __construct(private FlowGraph $graph, private FlowNeeds $needs, private Collection $packages) {}

    /** @return list<array> fase mesin */
    public function phases(): array
    {
        return array_map(fn ($i) => $this->phase($i), array_keys($this->graph->segments));
    }

    private function phase(int $i): array
    {
        $seg = $this->graph->segments[$i];
        $source = $this->graph->nodes[$seg['source']];
        $close = $this->graph->nodes[$seg['close']];
        $last = $i === count($this->graph->segments) - 1;
        $title = trim($source['title'] ?? '');

        // Kotak OPD yang ditandai lanjut otomatis: hasil dikirim, lalu bagian berikutnya langsung berjalan.
        $auto = $i > 0 && ! empty($source['auto']);

        $stageIds = [...$seg['teams'], ...$seg['opds']];
        $order = array_flip(array_map('strval', array_keys($this->graph->nodes)));
        usort($stageIds, fn ($a, $b) => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));

        $phase = [
            'key' => 'f'.($i + 1),
            'name' => trim($source['phase_name'] ?? '') ?: ($i === 0 ? 'Pengajuan' : ($title ?: 'Lanjutan '.($i + 1))),
            'opened_by' => $i === 0 ? 'submission' : ($auto ? 'auto' : 'opd'),
            'result_label' => ($close['result_label'] ?? null) ?: ($last ? 'Hasil akhir' : 'Hasil tahap '.($i + 1)),
            'service_cards' => $auto ? [] : $this->formCards($source, $seg['check'] !== null),
            'items' => $this->items($source, $seg['teams']),
            'stages' => array_map(fn ($id) => $this->graph->kind($id) === 'opd' ? $this->opdStage($id, $seg) : $this->stage($id, $seg), $stageIds),
            'verify' => $seg['check'] !== null,
        ];
        if ($i > 0 && ! $auto) {
            $phase['opening_card'] = array_filter(['title' => $title ?: 'Lanjutkan permohonan', 'description' => $source['description'] ?? null]);
            if (! empty($source['wait'])) {
                $phase['wait'] = $source['wait'];
            }
        }
        if ($seg['result'] === null) {
            $phase['closing'] = 'team';
        }
        if (! empty($close['inventory_status'])) {
            $phase['on_complete'] = ['inventory_status' => $close['inventory_status']];
        }

        return $phase;
    }

    /** Formulir kotak OPD menjadi satu kartu layanan; tanpa Tim Verifikasi di awal tanda periksa diabaikan. */
    private function formCards(array $source, bool $checked): array
    {
        $comps = $source['form']['components'] ?? [];
        if (! $comps) {
            return [];
        }
        if (! $checked) {
            $comps = array_map(fn ($c) => array_diff_key($c, ['verify' => 0, 'verify_hint' => 0]), $comps);
        }

        // form.key dari penyusun lama dipertahankan: bot dan aplikasi mengisi formulir memakai kunci ini.
        return [['key' => ($source['form']['key'] ?? null) ?: 'f_'.$source['id'], 'title' => ($source['form']['title'] ?? null) ?: 'Formulir permohonan',
            'description' => $source['form']['description'] ?? null, 'components' => array_values($comps)]];
    }

    /** Item pilihan OPD: yang dipilih di kotak OPD, atau semua item tugas di bagian itu. */
    private function items(array $source, array $teams): array
    {
        $of = fn (array $ids) => collect($ids)->flatMap(fn ($id) => $this->packages->get($this->graph->nodes[$id]['package'] ?? '')?->items->pluck('id') ?? [])->unique()->values();

        // Pilihan yang ditandai admin boleh milik tim di bagian lain (mis. ditanyakan sekarang, dikerjakan di bagian berikutnya).
        return is_array($source['items'] ?? null) ? $of(array_keys($this->graph->nodes))->intersect($source['items'])->values()->all() : $of($teams)->all();
    }

    private function afterFor(string $id, array $seg): array
    {
        $after = [];
        foreach ($this->graph->prevOf($id) as $p) {
            $after[] = $p === $seg['source'] ? '@start' : ($p === $seg['check'] ? 'ver' : $p);
        }
        if (array_diff($after, ['@start'])) {
            $after = array_values(array_diff($after, ['@start']));
        }

        return $after;
    }

    private function stage(string $id, array $seg): array
    {
        $node = $this->graph->nodes[$id];
        $pkgCode = $node['package'] ?? '';
        $stage = [
            'key' => $id,
            'team' => $this->graph->teamCode($id),
            'package' => $pkgCode,
            'name' => trim($node['name'] ?? '') ?: ($this->packages->get($pkgCode)?->name ?? 'Langkah tim'),
            'after' => $this->afterFor($id, $seg),
            'reads' => array_values(array_unique($this->needs->reads[$id] ?? [])),
        ];
        if (! empty($node['optional'])) {
            $stage += ['optional' => true, 'optional_hint' => $node['optional_hint'] ?? ''] + array_filter(['optional_field' => $node['optional_field'] ?? null]);
        }
        if ((int) ($node['stall_days'] ?? 0) > 0) {
            $stage['stall_days'] = min(90, (int) $node['stall_days']);
        }
        if ($card = $this->startCard($id, $seg)) {
            $stage['start_card'] = $card;
        }

        return $stage;
    }

    /** Kotak OPD di satu cabang (docs/09 poin 1): langkah tipe "opd" di fase yang sama, hanya menahan cabangnya. */
    private function opdStage(string $id, array $seg): array
    {
        $node = $this->graph->nodes[$id];
        $title = trim($node['title'] ?? '') ?: 'Tunggu data OPD';
        $comps = array_map(fn ($c) => array_diff_key($c, ['verify' => 0, 'verify_hint' => 0]), array_values($node['form']['components'] ?? []));
        $stage = [
            'key' => $id,
            'type' => 'opd',
            'name' => $title,
            'after' => $this->afterFor($id, $seg),
            'form' => [
                'key' => 'f_'.$id,
                'title' => trim($node['form']['title'] ?? '') ?: $title,
                'description' => $node['form']['description'] ?? ($node['description'] ?? null),
                'components' => $comps,
            ],
        ];
        if (! empty($node['wait'])) {
            $stage['wait'] = $node['wait'];
        }

        return $stage;
    }

    /**
     * Isian "tanya saat tim mulai" untuk satu kotak tim: yang diatur di kotak OPD ditambah kebutuhan tim
     * yang belum ditanyakan di kotak OPD (docs/09 poin 4: otomatis jadi formulir susulan saat tim mulai).
     */
    private function startCard(string $id, array $seg): ?array
    {
        $source = $this->graph->nodes[$seg['source']];
        $mine = $this->needs->fromOpd[$id] ?? [];
        $anyone = array_merge(...array_values(array_map(fn ($t) => $this->needs->fromOpd[$t] ?? [], array_combine($seg['teams'], $seg['teams']))) ?: [[]]);
        $first = ! array_intersect($this->graph->prevOf($id), $seg['teams']);
        $comps = array_values(array_filter($source['later']['components'] ?? [], function ($c) use ($mine, $anyone, $first) {
            $names = FlowNeeds::provides($c);

            return array_intersect($names, $mine) || (! array_intersect($names, $anyone) && $first);
        }));
        $comps = array_map(fn ($c) => array_diff_key($c, ['verify' => 0, 'verify_hint' => 0]), $comps);

        $existingKeys = array_column($comps, 'key');
        foreach ($this->needs->unaskedByStage[$id] ?? [] as $u) {
            $k = 'auto_'.(Str::slug($u['need'], '_') ?: 'data');
            if (! in_array($k, $existingKeys, true)) {
                $existingKeys[] = $k;
                $comps[] = ['key' => $k, 'type' => 'text', 'label' => $u['label'], 'required' => true, 'need' => $u['need']];
            }
        }

        if (! array_filter($comps, fn ($c) => ! ComponentRules::isDisplay($c))) {
            return null;
        }

        return ['key' => 'f_'.$source['id'].'_later', 'title' => ($source['later']['title'] ?? null) ?: 'Data tambahan',
            'description' => $source['later']['description'] ?? null, 'components' => $comps];
    }
}
