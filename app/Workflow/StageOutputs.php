<?php

namespace App\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use Illuminate\Http\UploadedFile;

/**
 * Menyimpan hasil kerja tim (berkas, tautan, atau tulisan) satu tahap dan memeriksa yang wajib. Dipakai CompleteStage (tahap utuh)
 * dan CompletePart (satu bagian sub-tim). Hasil wajib sudah terkirim oleh bagian lain atau milik bagian yang dilewati dianggap terpenuhi.
 */
final class StageOutputs
{
    /** Selalu tersedia, agar tim bisa mengirim apa pun ke tim berikutnya walau tugasnya tidak menyebutkannya. */
    public const EXTRA = ['key' => 'kiriman_lain', 'label' => 'Kiriman lain untuk tim berikutnya', 'required' => false, 'official' => false];

    public function __construct(private StageGuard $guard) {}

    /** Definisi hasil kerja paket tahap ini, ditambah kiriman bebas: [{key, label, required, official}]. */
    public static function defs(ServiceRequest $r, RequestStage $s): array
    {
        return [...($s->package ? Definition::of($r->version)->packages()->outputs($s->package->code) : []), self::EXTRA];
    }

    /**
     * @param  array<string, UploadedFile|string|array{file?: UploadedFile, link?: string, text?: string}>  $given
     * @param  string[]|null  $only  batasi ke kunci hasil kerja ini (bagian); null = semua
     * @param  bool  $replace  kiriman lama berkunci sama ditandai diganti
     * @return string[] label yang disimpan
     */
    public function store(ServiceRequest $r, RequestStage $s, array $given, ?array $only = null, bool $replace = false): array
    {
        $saved = [];
        $given = array_filter(array_map(fn ($v) => array_filter(is_array($v) ? $v : [$v instanceof UploadedFile ? 'file' : 'link' => $v], fn ($x) => filled($x)), $given));
        $defs = collect($this->defs($r, $s))->when($only !== null, fn ($c) => $c->filter(fn ($o) => in_array($o['key'], $only, true)));
        $done = StageOutput::where('request_stage_id', $s->id)->pluck('output_key')->all();
        $skipped = $s->parts()->where('status', 'skipped')->pluck('output_keys')->flatten()->all();
        foreach ($defs as $o) {
            if (! empty($o['required']) && empty($given[$o['key']]) && ! in_array($o['key'], [...$done, ...$skipped], true)) {
                $this->guard->fail("outputs.{$o['key']}", "Lampirkan {$o['label']} sebelum menandai selesai.");
            }
        }
        foreach ($defs as $o) {
            $v = $given[$o['key']] ?? null;
            if (! $v) {
                continue;
            }
            if ($replace) {
                StageOutput::where('request_stage_id', $s->id)->where('output_key', $o['key'])->whereNull('replaced_at')->update(['replaced_at' => now()]);
            }
            $file = $v['file'] ?? null;
            $link = $file ? null : ($v['link'] ?? null);
            StageOutput::create([
                'service_request_id' => $r->id, 'request_stage_id' => $s->id, 'output_key' => $o['key'], 'label' => $o['label'],
                // Tulisan saja tidak ikut lampiran resmi, karena lampiran resmi terbaca OPD.
                'official' => ! empty($o['official']) && ($file || $link), 'uploaded_by' => auth()->id() ?? 0,
                'link' => $link, 'text' => $v['text'] ?? null,
            ] + ($file ? ['path' => $file->store("permohonan/{$r->id}/keluaran"), 'original_name' => $file->getClientOriginalName(), 'size' => $file->getSize()] : []));
            $saved[] = $o['label'];
        }

        return $saved;
    }
}
