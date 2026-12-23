<?php

namespace App\Workflow;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use Illuminate\Http\UploadedFile;

/**
 * Menyimpan hasil kerja tim (berkas atau tautan) satu tahap dan memeriksa yang wajib. Dipakai CompleteStage (tahap utuh)
 * dan CompletePart (satu bagian sub-tim). Hasil wajib sudah terkirim oleh bagian lain atau milik bagian yang dilewati dianggap terpenuhi.
 */
final class StageOutputs
{
    public function __construct(private StageGuard $guard) {}

    /** Definisi hasil kerja paket tahap ini: [{key, label, required, official}]. */
    public function defs(ServiceRequest $r, RequestStage $s): array
    {
        return $s->package ? Definition::of($r->version)->packages()->outputs($s->package->code) : [];
    }

    /** @param  string[]|null  $only  batasi ke kunci hasil kerja ini (bagian); null = semua */
    public function store(ServiceRequest $r, RequestStage $s, array $given, ?array $only = null): void
    {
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
            StageOutput::create([
                'service_request_id' => $r->id, 'request_stage_id' => $s->id, 'output_key' => $o['key'], 'label' => $o['label'],
                'official' => (bool) ($o['official'] ?? false), 'uploaded_by' => auth()->id() ?? 0,
            ] + ($v instanceof UploadedFile
                ? ['path' => $v->store("permohonan/{$r->id}/keluaran"), 'original_name' => $v->getClientOriginalName(), 'size' => $v->getSize()]
                : ['link' => (string) $v]));
        }
    }
}
