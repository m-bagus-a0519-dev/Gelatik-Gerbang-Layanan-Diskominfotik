<?php

namespace App\Workflow\Flow;

use App\Workflow\ComponentRules;
use App\Workflow\TitleQuestion;
use Illuminate\Support\Collection;

/**
 * Peringatan isi yang terlewat sebelum terbit (docs/28 A2): nama bawaan, formulir kosong, nama hasil kosong, dan tidak ada
 * pertanyaan yang diperiksa. Tidak pernah menahan terbit; "node" = kotak yang dibuka saat peringatannya ditekan.
 */
final class FlowContentWarnings
{
    /** Label yang dulu terisi otomatis menurut jenisnya. "Tanggal" tidak ikut karena wajar dipakai sebagai pertanyaan. */
    private const DEFAULT_LABELS = ['Isian panjang', 'Isian singkat', 'Unggah file', 'Pilih satu', 'Pilih beberapa', 'Angka', 'Tautan (URL)', 'Ya / tidak', 'Tabel isian', 'Judul bagian', 'Teks info'];

    private const DEFAULT_OPTIONS = ['Pilihan 1', 'Pilihan 2'];

    /** @param Collection<string, \App\Models\Package> $packages menurut kode */
    public static function check(FlowGraph $graph, Collection $packages, bool $emergency = false): array
    {
        $out = [];
        $warn = function (string $node, string $message) use (&$out) {
            $out[] = ['node' => $node, 'level' => 'warning', 'message' => $message];
        };
        foreach ($graph->ofKind('start', 'opd') as $id) {
            if (! empty($graph->nodes[$id]['auto'])) {
                continue; // lanjut otomatis: formulirnya tidak tampil
            }
            foreach ($graph->nodes[$id]['form']['components'] ?? [] as $c) {
                $label = trim((string) ($c['label'] ?? ''));
                if (in_array($label, self::DEFAULT_LABELS, true)) {
                    $warn($id, "Pertanyaan \"{$label}\" masih memakai nama bawaan. Tulis pertanyaan yang dibaca OPD.");
                }
                if ($emergency && $graph->kind($id) === 'start' && ($c['type'] ?? '') === 'upload' && ! empty($c['required'])) {
                    $warn($id, ($label === '' ? 'Satu unggahan' : "Unggahan \"{$label}\"").' wajib diisi, jadi laporan darurat tertahan sampai berkasnya ada. Matikan Wajib bila bisa menyusul.');
                }
                if (! empty($c['as_title']) && ! TitleQuestion::usable($c)) {
                    $warn($id, "Jawaban \"{$label}\" belum bisa menjadi judul permohonan. Pertanyaannya harus wajib, selalu tampil, dan tidak rahasia. Sementara itu OPD mengisi judul sendiri.");
                }
                if (in_array($c['type'] ?? '', ['choice', 'multi'], true) && array_values($c['options'] ?? []) === self::DEFAULT_OPTIONS) {
                    $warn($id, ($label === '' ? 'Satu pertanyaan' : "Pertanyaan \"{$label}\"")." masih memakai pilihan bawaan \"Pilihan 1\" dan \"Pilihan 2\".");
                }
            }
        }
        foreach ($graph->ofKind('team') as $id) {
            $task = $packages->get($graph->nodes[$id]['package'] ?? '');
            if ($task && ! $task->outputs) {
                $warn($id, "Tugas \"{$task->name}\" belum punya daftar hasil, jadi berkas dari tim tidak ikut terkirim ke OPD dan harus diunggah ulang Tim Verifikasi. Tambahkan hasilnya di menu Tugas tim.");
            }
        }
        foreach ($graph->segments as $i => $seg) {
            $source = $graph->nodes[$seg['source']];
            $questions = empty($source['auto']) ? self::questions($source) : [];
            if ($i === 0 && ! $questions && ! self::asksElsewhere($graph, $seg['teams'], $packages)) {
                $warn($seg['source'], 'Formulir pengajuan belum punya pertanyaan. OPD hanya akan mengisi judul permohonan.');
            }
            if ($seg['check'] !== null && $questions && ! array_filter($questions, fn ($c) => ! empty($c['verify']))) {
                $warn($seg['check'], 'Belum ada pertanyaan yang ditandai untuk diperiksa. Centang di kotak Tim Verifikasi ini supaya jelas apa yang dicek.');
            }
            if (trim((string) ($graph->nodes[$seg['close']]['result_label'] ?? '')) === '') {
                $warn($seg['close'], 'Nama hasil yang diterima OPD masih kosong. Isi, misalnya "Surat rekomendasi".');
            }
        }
        foreach ($graph->ofKind('opd') as $id) {
            if (! $graph->isGateOpd($id) && ! self::questions($graph->nodes[$id])) {
                $warn($id, 'Kotak ini meminta data, tetapi formulirnya belum punya pertanyaan.');
            }
        }

        return $out;
    }

    private static function questions(array $node): array
    {
        return array_filter($node['form']['components'] ?? [], fn ($c) => ! ComponentRules::isDisplay($c));
    }

    /** OPD tetap memilih kebutuhan atau mengisi formulir pengajuan milik tugas tim. */
    private static function asksElsewhere(FlowGraph $graph, array $teams, Collection $packages): bool
    {
        return collect($teams)->map(fn ($id) => $packages->get($graph->nodes[$id]['package'] ?? ''))->filter()
            ->contains(fn ($p) => $p->items->isNotEmpty() || $p->cards->contains(fn ($c) => $c->show_when === 'submission' && $c->kind === 'request'));
    }
}
