<?php

namespace App\Workflow\Flow;

/**
 * Gambar alur penyusun (definition.flow): kotak OPD, tim, Tim Verifikasi, dan garisnya.
 * Sesuai docs/09 dan docs/28 R10:
 * - Kotak OPD di tengah hanya meminta data: langkah tipe "opd" di fase yang sama ("branch"), di mana pun letaknya.
 * - Kotak OPD dengan pilihan "Kirim hasil dulu, lalu mulai bagian baru" (new_phase) membagi alur menjadi fase ("gate", status Jeda).
 * - Kotak Tim Verifikasi di awal segmen = periksa berkas, di ujung = hasil akhir, di tengah = tim biasa.
 */
final class FlowGraph
{
    /** @var array<string, array> simpul menurut id */
    public array $nodes = [];

    private array $next = [];

    private array $prev = [];

    /** @var list<array{source: string, close: string, teams: list<string>, opds: list<string>, check: ?string, result: ?string}> */
    public array $segments = [];

    /** @var array<string, 'check'|'result'|'team'> peran tiap kotak Tim Verifikasi */
    public array $verifRoles = [];

    /** @var array<string, 'gate'|'branch'> peran tiap kotak OPD di tengah alur */
    public array $opdRoles = [];

    /** @var list<string> kotak OPD yang dilewati semua jalur */
    public array $trunkOpds = [];

    /** @var list<array{node?: string, message: string}> */
    public array $errors = [];

    public function __construct(array $flow)
    {
        foreach ($flow['nodes'] ?? [] as $n) {
            $id = (string) ($n['id'] ?? '');
            if (! preg_match('/^[A-Za-z0-9_-]{1,30}$/', $id) || $id === 'ver' || isset($this->nodes[$id])) {
                $this->error(null, 'Ada kotak tanpa nomor yang sah atau bernomor ganda.');

                continue;
            }
            $this->nodes[$id] = $n;
            $this->next[$id] = $this->prev[$id] = [];
        }
        foreach ($flow['edges'] ?? [] as $e) {
            $a = $e['from'] ?? '';
            $b = $e['to'] ?? '';
            if (! isset($this->nodes[$a], $this->nodes[$b]) || $a === $b || $this->kind($a) === 'end' || $this->kind($b) === 'start') {
                $this->error(null, 'Ada garis yang tidak sah. Hapus lalu gambar ulang.');

                continue;
            }
            $this->next[$a][$b] = $b;
            $this->prev[$b][$a] = $a;
        }
        if (count($this->ofKind('start')) !== 1 || count($this->ofKind('end')) !== 1) {
            $this->error(null, 'Alur perlu tepat satu kotak "OPD mengajukan" dan satu "OPD menerima hasil".');

            return;
        }
        if ($this->hasCycle()) {
            $this->error(null, 'Ada garis melingkar. Hapus salah satu garisnya.');

            return;
        }
        $this->classifyOpds();
        $this->split();
    }

    public function kind(string $id): string
    {
        return $this->nodes[$id]['kind'] ?? '';
    }

    /** Kode tim untuk kotak tim atau kotak Tim Verifikasi di tengah (VER). */
    public function teamCode(string $id): string
    {
        if ($this->kind($id) === 'verif') {
            return $this->nodes[$id]['team'] ?? 'VER';
        }

        return $this->nodes[$id]['team'] ?? '';
    }

    public function isGateOpd(string $id): bool
    {
        return ($this->opdRoles[$id] ?? null) === 'gate';
    }

    public function isTeamStage(string $id): bool
    {
        return $this->kind($id) === 'team' || ($this->kind($id) === 'verif' && ($this->verifRoles[$id] ?? null) === 'team');
    }

    /** @return list<string> */
    public function ofKind(string ...$kinds): array
    {
        return array_values(array_map('strval', array_keys(array_filter($this->nodes, fn ($n) => in_array($n['kind'] ?? '', $kinds, true)))));
    }

    /** @return list<string> */
    public function prevOf(string $id): array
    {
        return array_map('strval', array_values($this->prev[$id] ?? []));
    }

    /** Indeks bagian tempat simpul berada. */
    public function segmentOf(string $id): ?int
    {
        foreach ($this->segments as $i => $s) {
            if (in_array($id, $s['teams'], true) || in_array($id, $s['opds'], true) || $s['check'] === $id || $s['result'] === $id) {
                return $i;
            }
        }

        return null;
    }

    /** Semua kotak tim (termasuk Verifikasi di tengah) yang berjalan sebelum simpul ini. */
    public function teamsBefore(string $id): array
    {
        $seg = $this->segmentOf($id) ?? 0;
        $out = [];
        for ($i = 0; $i < $seg; $i++) {
            $out = [...$out, ...$this->segments[$i]['teams']];
        }
        $seen = [];
        $stack = $this->prevOf($id);
        while ($stack) {
            $n = array_pop($stack);
            if (isset($seen[$n]) || $this->kind($n) === 'start' || $this->isGateOpd($n)) {
                continue;
            }
            $seen[$n] = true;
            if ($this->isTeamStage($n)) {
                $out[] = $n;
            }
            $stack = [...$stack, ...$this->prevOf($n)];
        }

        return array_values(array_unique($out));
    }

    /** Semua kotak OPD peminta data yang berjalan sebelum simpul ini di segmen yang sama. */
    public function branchOpdsBefore(string $id): array
    {
        $out = [];
        $seen = [];
        $stack = $this->prevOf($id);
        while ($stack) {
            $n = array_pop($stack);
            if (isset($seen[$n]) || $this->kind($n) === 'start' || $this->isGateOpd($n)) {
                continue;
            }
            $seen[$n] = true;
            if ($this->kind($n) === 'opd' && ! $this->isGateOpd($n)) {
                $out[] = $n;
            }
            $stack = [...$stack, ...$this->prevOf($n)];
        }

        return array_values(array_unique($out));
    }

    /**
     * Kotak OPD berganti fase hanya bila dipilih admin, dan hanya sah bila dilewati semua jalur (cut vertex).
     * Jalur yang belum ditarik garis ke "end" dianggap otomatis menuju "end" saat memeriksa keterjangkauan.
     */
    private function classifyOpds(): void
    {
        $start = $this->ofKind('start')[0];
        $end = $this->ofKind('end')[0];
        $reachable = $this->reachableFrom($start, null);
        $aug = $this->next;
        foreach ($reachable as $n) {
            if ($n !== $start && $n !== $end && empty($this->next[$n])) {
                $aug[$n][$end] = $end;
            }
        }
        foreach ($this->ofKind('opd') as $o) {
            if (! in_array($o, $reachable, true)) {
                continue;
            }
            $without = $this->reachableFrom($start, $o, $aug);
            $trunk = ! in_array($end, $without, true);
            if ($trunk) {
                $this->trunkOpds[] = $o;
            }
            $wanted = ! empty($this->nodes[$o]['new_phase']);
            $this->opdRoles[$o] = $trunk && $wanted ? 'gate' : 'branch';
            if ($wanted && ! $trunk) {
                $this->error($o, 'Kotak OPD yang memulai bagian baru harus dilewati semua jalur. Sambungkan semua jalur ke kotak ini atau matikan "Kirim hasil dulu, lalu mulai bagian baru".');
            }
        }
    }

    private function reachableFrom(string $start, ?string $skip, ?array $adj = null): array
    {
        $adj ??= $this->next;
        $seen = [$start => true];
        $stack = [$start];
        while ($stack) {
            $cur = array_pop($stack);
            foreach ($adj[$cur] ?? [] as $m) {
                $m = (string) $m;
                if ($m === $skip || isset($seen[$m])) {
                    continue;
                }
                $seen[$m] = true;
                $stack[] = $m;
            }
        }

        return array_map('strval', array_keys($seen));
    }

    private function split(): void
    {
        $owner = [];
        $source = $this->ofKind('start')[0];
        $done = [];
        while ($source !== null) {
            $done[] = $source;
            [$work, $bounds] = $this->reach($source);
            foreach ($work as $n) {
                if (isset($owner[$n])) {
                    $this->error($n, 'Garis melompati kotak OPD yang memulai bagian baru: kotak ini dicapai dari dua sisi kotak OPD.');

                    return;
                }
                $owner[$n] = $source;
            }
            $mids = array_values(array_filter($bounds, fn ($b) => $this->isGateOpd($b)));
            if (count($mids) > 1 || ($mids && in_array($mids[0], $done, true))) {
                $this->error($mids[0], 'Kotak OPD yang memulai bagian baru harus berurutan satu per satu.');

                return;
            }
            $this->addSegment($source, $mids[0] ?? $this->ofKind('end')[0], $work);
            $source = $mids[0] ?? null;
        }
        foreach ($this->ofKind('opd') as $o) {
            if (! $this->prev[$o]) {
                $this->error($o, 'Kotak OPD ini belum punya garis masuk dari alur.');
            } elseif (! in_array($o, $done, true) && ! isset($owner[$o])) {
                $this->error($o, 'Kotak OPD ini tidak tersambung dari "OPD mengajukan".');
            }
        }
        foreach ($this->ofKind('team', 'verif') as $n) {
            if (! $this->prev[$n]) {
                $this->error($n, 'Kotak ini belum punya garis masuk.');
            } elseif (! isset($owner[$n])) {
                $this->error($n, 'Kotak ini tidak tersambung dari "OPD mengajukan".');
            }
        }
        $this->checkClosing();
    }

    /** Simpul kerja yang dicapai dari satu kotak OPD pembuka fase tanpa melewati pembuka fase lain. */
    private function reach(string $source): array
    {
        $work = $bounds = [];
        $stack = array_values($this->next[$source]);
        while ($stack) {
            $n = (string) array_pop($stack);
            if ($this->kind($n) === 'end' || $this->isGateOpd($n)) {
                $bounds[$n] = $n;
            } elseif (! isset($work[$n])) {
                $work[$n] = $n;
                $stack = [...$stack, ...array_values($this->next[$n])];
            }
        }

        return [array_map('strval', array_values($work)), array_map('strval', array_values($bounds))];
    }

    /**
     * Kelompokkan isi bagian:
     * - Kotak OPD yang hanya meminta data → $seg['opds']
     * - Kotak Tim Verifikasi: tepat setelah $source = 'check'; di ujung segmen (hanya keluar ke $close / kosong)
     *   setelah minimal satu kotak tim/opd = 'result'; posisi lain di tengah = 'team' (tim biasa, docs/09 poin 2).
     */
    private function addSegment(string $source, string $close, array $work): void
    {
        $seg = ['source' => $source, 'close' => $close, 'teams' => [], 'opds' => [], 'check' => null, 'result' => null];
        foreach ($work as $n) {
            $kind = $this->kind($n);
            if ($kind === 'team') {
                $seg['teams'][] = $n;

                continue;
            }
            if ($kind === 'opd') {
                $seg['opds'][] = $n;

                continue;
            }
            // kind === 'verif'
            $prevs = $this->prevOf($n);
            $nexts = array_values($this->next[$n]);
            $onlyToClose = empty(array_diff($nexts, [$close]));
            $hasWorkBefore = (bool) array_filter($prevs, fn ($p) => $p !== $source);

            if ($prevs === [$source] && $seg['check'] === null) {
                $seg['check'] = $n;
                $this->verifRoles[$n] = 'check';
            } elseif ($hasWorkBefore && $onlyToClose && $seg['result'] === null) {
                $seg['result'] = $n;
                $this->verifRoles[$n] = 'result';
            } else {
                $seg['teams'][] = $n;
                $this->verifRoles[$n] = 'team';
            }
        }
        $order = array_flip(array_map('strval', array_keys($this->nodes)));
        usort($seg['teams'], fn ($a, $b) => $order[$a] <=> $order[$b]);
        usort($seg['opds'], fn ($a, $b) => $order[$a] <=> $order[$b]);
        $this->segments[] = $seg;
    }

    /** Setiap bagian butuh minimal satu tim; bila ada Verifikasi hasil akhir, semua tim/opd mengarah ke sana. */
    private function checkClosing(): void
    {
        $last = count($this->segments) - 1;
        foreach ($this->segments as $i => $s) {
            if (! $s['teams']) {
                $this->error($s['source'], 'Sesudah kotak OPD ini perlu minimal satu tim.');
            }
            $allWork = [...$s['teams'], ...$s['opds']];
            if ($s['result']) {
                foreach ($allWork as $t) {
                    if (! $this->reaches($t, $s['result'])) {
                        $this->error($t, 'Sambungkan kotak ini ke Tim Verifikasi penyusun hasil akhir.');
                    }
                }
            }
            if ($i === $last) {
                continue; // jalur tanpa garis keluar tersambung otomatis ke "OPD menerima hasil"
            }
            foreach (array_filter([...$allWork, $s['check'], $s['result']]) as $n) {
                if (! $this->reaches($n, $s['close'])) {
                    $this->error($n, 'Sambungkan kotak ini sampai ke kotak OPD berikutnya.');
                }
            }
        }
    }

    private function reaches(string $from, string $to): bool
    {
        $seen = [];
        $stack = [$from];
        while ($stack) {
            foreach ($this->next[array_pop($stack)] as $n) {
                if ((string) $n === $to) {
                    return true;
                }
                if (! isset($seen[$n])) {
                    $seen[$n] = true;
                    $stack[] = $n;
                }
            }
        }

        return false;
    }

    private function hasCycle(): bool
    {
        $degree = array_map('count', $this->prev);
        $queue = array_keys(array_filter($degree, fn ($d) => $d === 0));
        $visited = 0;
        while ($queue) {
            $n = array_pop($queue);
            $visited++;
            foreach ($this->next[$n] as $m) {
                if (--$degree[$m] === 0) {
                    $queue[] = $m;
                }
            }
        }

        return $visited < count($this->nodes);
    }

    private function error(?string $node, string $message): void
    {
        $this->errors[] = ($node === null ? [] : ['node' => $node]) + ['message' => $message];
    }
}
