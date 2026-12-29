<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * Centang "Sudah saya cocokkan" pada permintaan tim (docs/28 N1). Admin sendiri yang membaca dan mencocokkan; sistem hanya
 * mengingatkan yang belum dicentang dan tidak menahan terbit. Disimpan di flow.matched: kode tugas => sidik tulisannya,
 * sehingga centang lepas sendiri bila tim mengubah permintaannya.
 */
final class RequestMatch
{
    public static function mark(?string $detail): ?string
    {
        return filled($detail) ? substr(sha1(trim($detail)), 0, 12) : null;
    }

    /**
     * Judul formulir pengajuan milik tugas yang sudah menanyakan semua baris permintaannya (uji 30 Des, G2), atau null.
     * Baris dicocokkan dengan tulisan pertanyaannya, jadi satu baris saja yang belum ada membuat admin tetap diminta mencocokkan.
     */
    public static function askedBy(?string $detail, iterable $cards): ?string
    {
        $name = fn (string $t) => mb_strtolower(trim(preg_replace('/^\s*[-*•]\s*/u', '', $t)));
        $lines = array_filter(array_map($name, preg_split('/\R/u', (string) $detail)));
        $forms = collect($cards)->filter(fn ($c) => $c['show_when'] === 'submission' && $c['kind'] === 'request');
        $asked = $forms->flatMap(fn ($c) => array_column($c['components'] ?? [], 'label'))->map($name)->all();

        return $lines && ! array_diff($lines, $asked) ? $forms->pluck('title')->implode(', ') : null;
    }

    /** @param Collection<string, Package> $packages tugas yang dipakai kotak di alur, menurut kode */
    public static function check(FlowGraph $graph, Collection $packages, array $flow): array
    {
        $start = $graph->ofKind('start')[0] ?? null;
        if ($start === null) {
            return [];
        }
        $used = collect(array_keys($graph->nodes))->filter(fn ($id) => $graph->isTeamStage((string) $id))
            ->map(fn ($id) => $packages->get($graph->nodes[$id]['package'] ?? ''))->filter();
        // Tim Verifikasi yang memeriksa berkas tidak memilih tugas, jadi semua tugasnya yang bertulisan ikut dibaca admin.
        if (array_filter(array_column($graph->segments, 'check'))) {
            $used = $used->merge(Package::with('team', 'cards')->where('team_id', Team::verification()->id)->where('is_active', true)->whereNotNull('request_detail')->get());
        }
        $left = $used->filter(fn (Package $p) => ($mark = self::mark($p->request_detail)) !== null && ($flow['matched'][$p->code] ?? null) !== $mark && self::askedBy($p->request_detail, $p->cards) === null)
            ->unique('code')->map(fn (Package $p) => "{$p->team?->name} ({$p->name})")->values();

        return $left->isEmpty() ? [] : [['node' => (string) $start, 'level' => 'warning',
            'message' => 'Permintaan tim yang belum dicocokkan dengan formulir OPD: '.$left->implode(', ').'. Baca di "Yang diminta tim", lalu centang "Sudah saya cocokkan".']];
    }
}
