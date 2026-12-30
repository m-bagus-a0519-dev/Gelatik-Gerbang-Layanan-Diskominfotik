<?php

namespace App\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use App\Support\OutputPresenter;

/**
 * Syarat antartim (docs/28 R0 dan R4): tulisan syarat milik tugas, syarat tim berikutnya menurut garis, dan kewajiban
 * mengirim sesuatu (apa pun bentuknya) bila tim berikutnya punya syarat. Isi kiriman diperiksa tim penerima, bukan sistem.
 */
final class Handover
{
    public function __construct(private StageGuard $guard) {}

    /** @return array{detail: ?string, requirements: ?string} tulisan tugas menurut salinan versi layanannya */
    public static function texts(ServiceRequest $r, RequestStage $s): array
    {
        $p = $s->package ? Definition::of($r->version)->packages()->package($s->package->code) : null;

        return ['detail' => $p?->request_detail, 'requirements' => $p?->requirements];
    }

    /** @return list<array{name: string, team: string, requirements: string}> tim berikutnya yang punya syarat; kotak OPD dan langkah yang dilewati ditembus */
    public static function next(ServiceRequest $r, RequestStage $s): array
    {
        $stages = $r->stages()->with(['team', 'package'])->where('phase_key', $s->phase_key)->get();
        $todo = [$s->stage_key];
        $seen = $out = [];
        while ($todo) {
            $key = array_shift($todo);
            foreach ($stages as $x) {
                if (isset($seen[$x->stage_key]) || ! in_array($key, $x->after ?? [], true)) {
                    continue;
                }
                $seen[$x->stage_key] = true;
                if ($x->type === 'opd' || $x->status === 'skipped') {
                    $todo[] = $x->stage_key;
                } elseif ($x->type === 'team' && filled($need = self::unmet($r, $x, $s))) {
                    $out[] = ['name' => $x->name, 'team' => $x->team->name, 'requirements' => $need];
                }
            }
        }

        return $out;
    }

    /** Tulisan syarat tahap $x tanpa baris yang hasilnya sudah dikirim tim lain sebelumnya; dicocokkan dengan nama hasilnya, tulisan bebas tetap ditagih. */
    private static function unmet(ServiceRequest $r, RequestStage $x, RequestStage $sender): string
    {
        $from = OutputPresenter::upstream($r, $x)->pluck('id')->reject(fn ($id) => $id === $sender->id);
        $name = fn (string $line) => mb_strtolower(trim(preg_replace('/^\s*[-*•]\s*|\s*\(dari tim lain\)\s*$/iu', '', $line)));
        $sent = StageOutput::whereIn('request_stage_id', $from)->whereNull('replaced_at')->pluck('label')->map($name)->all();
        $lines = preg_split('/\R/u', (string) self::texts($r, $x)['requirements']);

        return trim(implode("\n", array_filter($lines, fn ($line) => $name($line) === '' || ! in_array($name($line), $sent, true))));
    }

    /** Tolak selesai tanpa kiriman bila tim berikutnya punya syarat. Catatan serah terima juga dihitung kiriman. */
    public function ensureSent(ServiceRequest $r, RequestStage $s, ?string $note): void
    {
        if (filled($note) || StageOutput::where('request_stage_id', $s->id)->whereNull('replaced_at')->exists()) {
            return;
        }
        if ($next = self::next($r, $s)) {
            $this->guard->fail('handover', 'Kirim sesuatu untuk '.implode(' dan ', array_unique(array_column($next, 'team'))).': berkas, tautan, atau tulisan. Bila tidak ada, tulis alasannya di catatan.');
        }
    }
}
