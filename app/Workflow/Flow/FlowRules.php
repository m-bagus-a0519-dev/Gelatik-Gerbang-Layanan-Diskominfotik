<?php

namespace App\Workflow\Flow;

use App\Models\Package;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * Pemeriksaan isi kotak pada gambar alur (tugas, opsional, rahasia). Bentuk gambarnya diperiksa FlowGraph.
 * Sesuai docs/09: langkah opsional tidak wajib Tim Verifikasi;
 * kotak Tim Verifikasi di tengah wajib memilih Tugas tim miliknya.
 */
final class FlowRules
{
    /** @param Collection<string, Package> $packages */
    public static function check(FlowGraph $graph, Collection $packages, array $flow = []): array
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
                $who = trim((string) ($node['name'] ?? '')) ?: ($graph->kind((string) $id) === 'verif' ? 'Tim Verifikasi' : (Team::where('code', $teamCode)->value('name') ?? (string) $id));
                $issues[] = ['node' => (string) $id, 'stage' => (string) $id, 'message' => "Kotak tim \"{$who}\" belum dipilih tugasnya."];

                continue;
            }
            if (! empty($node['optional']) && trim((string) ($node['optional_hint'] ?? '')) === '') {
                $issues[] = ['node' => (string) $id, 'stage' => (string) $id, 'message' => "\"{$pkg->name}\" opsional: isi keterangan kapan langkah ini dipilih atau dilewati."];
            }
        }
        $issues = [...$issues, ...self::verification($graph, ! empty($flow['emergency']))];
        $results = array_column($graph->segments, 'result', 'close');
        foreach ($graph->ofKind('opd') as $id) {
            if ($graph->isGateOpd($id) && $graph->prevOf($id) !== [$results[$id] ?? null]) {
                $issues[] = ['node' => $id, 'message' => 'Kotak ini memulai bagian baru, jadi hasil bagian sebelumnya harus lewat Tim Verifikasi. Taruh kotak Tim Verifikasi tepat sebelum kotak ini, atau matikan "Kirim hasil dulu, lalu mulai bagian baru".'];
            }
            if (empty($graph->nodes[$id]['auto'])) {
                continue;
            }
            if (! $graph->isGateOpd($id)) {
                $issues[] = ['node' => $id, 'message' => 'Lanjut otomatis hanya bisa untuk kotak OPD yang memulai bagian baru. Hapus kotak ini atau nyalakan "Kirim hasil dulu, lalu mulai bagian baru".'];
            } elseif (! empty($graph->nodes[$id]['form']['components'])) {
                $issues[] = ['node' => $id, 'level' => 'warning', 'message' => 'Kotak ini lanjut otomatis, jadi formulirnya tidak ditampilkan ke OPD.'];
            }
        }
        foreach ($graph->ofKind('start', 'opd') as $id) {
            $unnamed = empty($graph->nodes[$id]['auto']) ? count(array_filter($graph->nodes[$id]['form']['components'] ?? [], fn ($c) => trim((string) ($c['label'] ?? '')) === '')) : 0;
            if ($unnamed) {
                $issues[] = ['node' => $id, 'message' => "{$unnamed} pertanyaan di formulir ini belum ditulis."];
            }
            foreach ($graph->nodes[$id]['form']['components'] ?? [] as $c) {
                if (! empty($c['secret']) && empty($c['recipients'])) {
                    $issues[] = ['node' => $id, 'message' => 'Isian rahasia "'.($c['label'] ?? '').'": pilih tim yang boleh membaca.'];
                }
            }
        }

        return $issues;
    }

    /**
     * Tim Verifikasi wajib memeriksa berkas di awal dan mengirim hasil di akhir (docs/28 R2, keputusan pemilik). Menahan terbit
     * saja; draf dan uji jalan tetap boleh. Layanan darurat: pemeriksaan berjalan bersamaan dengan tim teknis.
     */
    private static function verification(FlowGraph $graph, bool $emergency): array
    {
        if (! $graph->segments) {
            return []; // gambarnya sendiri belum sah
        }
        [$first, $last] = [$graph->segments[0], $graph->segments[count($graph->segments) - 1]];
        $issues = [];
        if ($first['check'] === null) {
            $issues[] = ['node' => $first['source'], 'message' => 'Belum ada Tim Verifikasi di awal. Taruh kotaknya tepat sesudah "OPD mengajukan" untuk memeriksa berkas.'];
        }
        if ($last['result'] === null) {
            $issues[] = ['node' => $last['close'], 'message' => 'Belum ada Tim Verifikasi di akhir. Taruh kotaknya tepat sebelum "OPD menerima hasil" untuk mengirim hasil.'];
        }
        if (! $emergency) {
            return $issues;
        }
        if ($first['teams'] && ! array_filter($first['teams'], fn ($t) => $graph->prevOf($t) === [$first['source']])) {
            $issues[] = ['node' => $first['source'], 'level' => 'warning', 'message' => 'Layanan darurat, tetapi semua tim masih menunggu berkas diperiksa. Tarik garis dari "OPD mengajukan" langsung ke tim teknis supaya bekerja bersamaan.'];
        }
        foreach ($graph->nodes[$first['source']]['form']['components'] ?? [] as $c) {
            if (($c['field'] ?? null) === 'surat_permohonan' && ! empty($c['required'])) {
                $issues[] = ['node' => $first['source'], 'level' => 'warning', 'message' => "Layanan darurat: \"{$c['label']}\" masih wajib diisi. Matikan wajibnya supaya surat boleh menyusul."];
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
