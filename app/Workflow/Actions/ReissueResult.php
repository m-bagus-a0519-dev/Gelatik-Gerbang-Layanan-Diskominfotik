<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\ResultReissued;
use App\Models\Activity;
use App\Models\Result;
use App\Models\StageOutput;
use App\Workflow\Notifier;
use App\Workflow\StageGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Penerbitan ulang hasil resmi (Fitur baris 52): kesalahan dokumen resmi diperbaiki dengan hasil baru yang
 * menggantikan hasil lama. Alur tidak mundur; lampiran resmi tim pindah ke hasil baru dan OPD diberi tahu.
 */
class ReissueResult
{
    public function __construct(private StageGuard $guard) {}

    public function handle(Result $old, string $title, ?UploadedFile $file, ?string $link, string $reason): Result
    {
        return DB::transaction(function () use ($old, $title, $file, $link, $reason) {
            $r = $this->guard->lockRequest($old->service_request_id);
            $old->refresh();
            if ($old->replaced_by) {
                $this->guard->fail('result', 'Hasil ini sudah diganti. Terbitkan ulang dari hasil yang terbaru.');
            }
            if (! $file && ! $link) {
                $this->guard->fail('file', 'Unggah berkas hasil atau isi tautan.');
            }
            $new = Result::create([
                'service_request_id' => $r->id, 'phase_key' => $old->phase_key, 'title' => $title,
                'path' => $file?->store("permohonan/{$r->id}/hasil"), 'original_name' => $file?->getClientOriginalName(),
                'link' => $link, 'note' => $reason, 'message' => $reason, 'sent_by' => auth()->id(),
            ]);
            $old->update(['replaced_by' => $new->id]);
            StageOutput::where('result_id', $old->id)->update(['result_id' => $new->id]);
            Activity::log($r, 'result_reissued', "Hasil resmi \"{$old->title}\" diterbitkan ulang sebagai \"{$title}\". Alasan: {$reason}");
            ResultReissued::dispatch($r, $new);
            Notifier::opd($r, 'Hasil resmi diterbitkan ulang', "\"{$title}\" menggantikan hasil sebelumnya. {$reason}");

            return $new;
        });
    }
}
