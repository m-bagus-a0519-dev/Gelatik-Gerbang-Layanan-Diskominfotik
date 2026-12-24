<?php

namespace App\Workflow\Flow;

use App\Models\Card;
use App\Workflow\Definition;
use App\Workflow\ItemOffer;
use Illuminate\Support\Str;

/**
 * Mengubah definisi bentuk lama (daftar fase dan tahap, tanpa gambar) menjadi gambar alur, supaya semua layanan disunting
 * di penyusun yang sama. Kunci tahap dipertahankan sebagai nomor kotak. Yang tidak bisa dibawa persis dicatat di
 * flow.notes dan ditampilkan ke admin website sebelum terbit. Versi terbit tidak pernah diubah oleh kelas ini.
 */
final class LegacyFlow
{
    private array $nodes = [];

    private array $edges = [];

    private array $notes = [];

    /** @var array<string, string> kunci tahap => nomor kotak */
    private array $ids = [];

    /** @var array<string, string> "kunciKartu.kunciIsian" lama => rujukan baru */
    private array $fields = [];

    private function __construct(private array $def) {}

    /** Definisi yang sudah berupa gambar dikembalikan apa adanya. */
    public static function convert(array $definition): array
    {
        if (FlowTranslator::isFlow($definition) || ! is_array($definition['phases'] ?? null) || ! $definition['phases']) {
            return $definition;
        }

        $flow = (new self($definition))->flow();
        // Kebutuhan tim yang dulu tidak ditanyakan sekarang muncul sebagai pertanyaan saat tim mulai; admin perlu tahu.
        foreach ((array) (FlowTranslator::run(['flow' => $flow])['analysis']['unasked'] ?? []) as $node => $needs) {
            if ($needs) {
                $flow['notes'][] = ['node' => (string) $node, 'text' => 'Versi lama tidak menanyakan "'.implode('", "', array_column($needs, 'label')).'" yang dibutuhkan tim. Sekarang ditanyakan ke OPD saat tim mulai, kecuali Anda memasukkannya ke formulir.'];
            }
        }

        return ['flow' => $flow] + $definition;
    }

    private function flow(): array
    {
        $def = new Definition($this->def);
        $emergency = $def->verificationMode() === 'auto';
        $phases = array_values($this->def['phases']);
        foreach ($phases as $p) {
            foreach ([...($p['stages'] ?? []), ...($p['gap_stages'] ?? [])] as $s) {
                $this->ids[$s['key']] = $this->id($s['key']);
            }
        }
        $sources = [];
        foreach ($phases as $i => $p) {
            $sources[$i] = $i === 0 ? 'start' : $this->id('o'.$i);
            $this->nodes[$sources[$i]] = $this->opdBox($sources[$i], $i, $p);
        }
        $this->nodes['end'] = ['id' => 'end', 'kind' => 'end'];
        foreach ($phases as $i => $p) {
            $this->phase($p, $sources[$i], $sources[$i + 1] ?? 'end', ! $emergency && $def->needsVerification($p), $i);
        }
        $teams = array_values(array_unique(array_filter(array_column($this->nodes, 'team'))));

        return ['teams' => ['@verif', ...$teams], 'nodes' => $this->layout(), 'edges' => array_map(fn ($e) => ['from' => $e[0], 'to' => $e[1]], array_values($this->edges))]
            + ($emergency ? ['emergency' => true] : []) + ($this->notes ? ['notes' => $this->notes] : []);
    }

    private function opdBox(string $id, int $i, array $p): array
    {
        $box = ['id' => $id, 'kind' => $i === 0 ? 'start' : 'opd', 'phase_name' => $p['name'] ?? ''];
        if ($i > 0 && ($p['opened_by'] ?? 'auto') !== 'opd') {
            $box['auto'] = true;
        } elseif ($i > 0) {
            $box += array_filter(['title' => $p['opening_card']['title'] ?? '', 'description' => $p['opening_card']['description'] ?? null, 'wait' => $p['wait'] ?? null]);
        }
        if ($form = $this->form($id, $p)) {
            $box['form'] = $form;
        }
        // Tanpa kunci items, bentuk lama menawarkan semua item di pengajuan dan tidak menawarkan apa pun di bagian lain.
        if (array_key_exists('items', $p)) {
            $box['items'] = array_values($p['items'] ?? []);
        } elseif ($i > 0) {
            $box['items'] = [];
        } elseif (count($this->def['phases']) > 1) {
            $box['items'] = array_values(array_unique(array_map(fn ($o) => $o['item']->id, ItemOffer::forPhase(new Definition($this->def), $p))));
        }

        return $box;
    }

    /** Satu kotak OPD = satu formulir: kartu kedua dan seterusnya disambung di bawahnya dengan judul kecil. */
    private function form(string $boxId, array $p): ?array
    {
        $cards = $p['service_cards'] ?? [];
        foreach (Card::whereIn('id', $p['ver_cards'] ?? [])->orderBy('position')->get() as $c) {
            $cards[] = ['key' => 'ver'.$c->id, 'title' => $c->title, 'description' => $c->description, 'components' => $c->components ?? []];
        }
        if (! $cards) {
            return null;
        }
        $used = $comps = [];
        foreach ($cards as $n => $card) {
            if ($n > 0) {
                $comps[] = ['key' => $this->unique('judul_'.$card['key'], $used), 'type' => 'heading', 'label' => $card['title']];
                if (! empty($card['description'])) {
                    $comps[] = ['key' => $this->unique('info_'.$card['key'], $used), 'type' => 'info', 'label' => $card['description']];
                }
            }
            $map = [];
            foreach ($card['components'] ?? [] as $c) {
                $map[$c['key']] = $this->unique($c['key'], $used);
                $this->fields["{$card['key']}.{$c['key']}"] = "{$cards[0]['key']}.{$map[$c['key']]}";
            }
            foreach ($card['components'] ?? [] as $c) {
                $c['key'] = $map[$c['key']];
                if (isset($c['show_if']['key'])) {
                    $c['show_if']['key'] = $map[$c['show_if']['key']] ?? $c['show_if']['key'];
                }
                $comps[] = $c;
            }
        }

        foreach (array_slice($cards, 1) as $c) {
            $this->notes[] = ['node' => $boxId, 'text' => "Formulir \"{$c['title']}\" digabung ke formulir \"{$cards[0]['title']}\". Pertanyaannya tetap sama; bila layanan ini diisi lewat bot, kabari pembuat botnya."];
        }

        return ['key' => $cards[0]['key'], 'title' => $cards[0]['title'], 'description' => $cards[0]['description'] ?? null, 'components' => $comps];
    }

    private function phase(array $p, string $source, string $close, bool $verify, int $i): void
    {
        $entry = $source;
        if ($verify) {
            $entry = $this->id('v_periksa'.($i + 1));
            $this->nodes[$entry] = ['id' => $entry, 'kind' => 'verif'];
            $this->line($source, $entry);
        }
        $own = $p['stages'] ?? [];
        $waited = array_merge([], ...array_map(fn ($s) => $s['after'] ?? [], $own));
        $lastOwn = array_values(array_diff(array_column($own, 'key'), $waited));
        foreach ($p['gap_stages'] ?? [] as $s) {
            // Masa jeda tidak dikenal gambar alur: langkahnya dikerjakan di akhir bagian, sebelum hasilnya dikirim.
            $own[] = ['after' => array_values(array_intersect($s['after'] ?? [], array_column($p['gap_stages'], 'key'))) ?: $lastOwn] + $s;
            $this->notes[] = ['node' => $this->ids[$s['key']], 'text' => "Langkah \"{$s['name']}\" di versi lama berjalan setelah hasil \"".($p['result_label'] ?? $p['name'] ?? '').'" dikirim. Di gambar ini langkah itu dikerjakan sebelum hasilnya dikirim'
                .(empty($s['optional']) ? '.' : ', bila dipilih Tim Verifikasi saat memeriksa berkas. Koordinator tim bisa melewatinya.')];
        }
        foreach ($own as $s) {
            $id = $this->ids[$s['key']];
            $box = ['id' => $id, 'kind' => 'team', 'team' => $s['team'] ?? '', 'package' => $s['package'] ?? '', 'name' => $s['name'] ?? '']
                + array_filter(['optional' => ! empty($s['optional']), 'optional_hint' => $s['optional_hint'] ?? null, 'stall_days' => $s['stall_days'] ?? null]);
            if (! empty($s['optional_field']) && isset($this->fields[$s['optional_field']])) {
                $box['optional_field'] = $this->fields[$s['optional_field']];
            }
            $this->nodes[$id] = $box;
            foreach ($s['after'] ?? ['ver'] ?: ['@start'] as $a) {
                $this->line($a === '@start' ? $source : ($a === 'ver' ? $entry : ($this->ids[$a] ?? $entry)), $id);
            }
        }
        $target = $close;
        if (($p['closing'] ?? null) !== 'team') {
            $target = $this->id('v_hasil'.($i + 1));
            $this->nodes[$target] = ['id' => $target, 'kind' => 'verif'];
            $this->line($target, $close);
        }
        // Kotak yang belum punya lanjutan di bagian ini menuju hasil akhir (atau langsung ke kotak OPD berikutnya).
        foreach (array_filter([$verify ? $entry : null, ...array_map(fn ($s) => $this->ids[$s['key']], $own)]) as $id) {
            if (! array_filter($this->edges, fn ($e) => $e[0] === $id)) {
                $this->line($id, $target);
            }
        }
        $this->nodes[$close] += array_filter(['result_label' => $p['result_label'] ?? null, 'inventory_status' => $p['on_complete']['inventory_status'] ?? null]);
    }

    private function line(string $from, string $to): void
    {
        $this->edges["{$from}>{$to}"] = [$from, $to];
    }

    /** Nomor kotak yang sah dan belum dipakai; kunci tahap lama dipakai apa adanya bila bisa. */
    private function id(string $want): string
    {
        $base = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', $want) ?: 'kotak', 0, 26);
        $taken = [...array_keys($this->nodes), ...array_values($this->ids), 'ver', 'start', 'end'];
        for ($id = $base, $n = 2; in_array($id, $taken, true); $n++) {
            $id = "{$base}_{$n}";
        }

        return $id;
    }

    private function unique(string $key, array &$used): string
    {
        $base = Str::limit($key, 56, '');
        for ($k = $base, $n = 2; in_array($k, $used, true); $n++) {
            $k = "{$base}_{$n}";
        }

        return $used[] = $k;
    }

    /**
     * Letak kotak: satu bagian satu baris besar supaya alur panjang terbaca tanpa digeser jauh; di dalamnya, kolom menurut
     * jalur terpanjang dari kotak OPD pembuka. Admin bisa menatanya ulang.
     */
    private function layout(): array
    {
        $part = $depth = array_fill_keys(array_keys($this->nodes), 0);
        $opens = fn (string $id) => ($this->nodes[$id]['kind'] ?? '') === 'opd';
        for ($round = 0; $round < count($this->nodes); $round++) {
            foreach ($this->edges as [$a, $b]) {
                $part[$b] = max($part[$b], min($part[$a] + ($opens($b) ? 1 : 0), count($this->nodes)));
                $depth[$b] = $opens($b) ? 0 : max($depth[$b], min($depth[$a] + 1, count($this->nodes)));
            }
        }
        $cells = [];
        foreach (array_keys($this->nodes) as $id) {
            $cells[$part[$id]][$depth[$id]][] = $id;
        }
        ksort($cells);
        $top = 0;
        foreach ($cells as $columns) {
            $rows = max(array_map('count', $columns));
            foreach ($columns as $col => $ids) {
                foreach ($ids as $n => $id) {
                    $this->nodes[$id] += ['x' => $col * 250, 'y' => (int) ($top + ($n + ($rows - count($ids)) / 2) * 100)];
                }
            }
            $top += $rows * 100 + 60;
        }

        return array_values($this->nodes);
    }
}
