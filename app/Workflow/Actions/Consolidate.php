<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\PhaseCompleted;
use App\Models\Activity;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Result;
use App\Models\StageOutput;
use App\Workflow\PhaseManager;
use App\Workflow\StageGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Tim Verifikasi mengonsolidasi fase: unggah hasil resmi (berkas atau tautan), lampirkan keluaran resmi tim, tutup fase.
 * Aksi otomatis dan notifikasi berjalan lewat event PhaseCompleted; fase berikutnya diurus PhaseManager.
 */
class Consolidate
{
    public function __construct(private StageGuard $guard, private PhaseManager $phases) {}

    public function handle(RequestStage $kons, string $title, ?UploadedFile $file, ?string $link, ?string $note): void
    {
        DB::transaction(function () use ($kons, $title, $file, $link, $note) {
            $r = $this->guard->lock($kons);
            $this->guard->type($kons, 'consolidation');
            $this->guard->status($kons, ['ready'], 'Hasil akhir belum siap: masih ada langkah yang berjalan.');
            if ($kons->notice === 'menunggu_tinjauan') {
                $this->guard->fail('stage', 'Masih menunggu jawaban tim yang Anda minta memperbaiki.');
            }
            if (! $file && ! $link) {
                $this->guard->fail('file', 'Unggah berkas hasil atau isi tautan.');
            }

            $result = Result::create([
                'service_request_id' => $r->id, 'phase_key' => $kons->phase_key, 'title' => $title,
                'path' => $file?->store("permohonan/{$r->id}/hasil"), 'original_name' => $file?->getClientOriginalName(),
                'link' => $link, 'note' => $note, 'message' => $note, 'sent_by' => auth()->id(),
            ]);
            self::attachOfficialOutputs($r->id, $kons->phase_key, $result);
            $kons->update(['status' => 'done', 'completed_at' => now(), 'started_at' => $kons->started_at ?? now(), 'handover_note' => $note]);
            $phaseName = RequestPhase::where('service_request_id', $r->id)->where('phase_key', $kons->phase_key)->value('name');
            Activity::log($r, 'result_sent', "Hasil resmi \"{$result->title}\" dikirim. Bagian \"{$phaseName}\" selesai.");

            PhaseCompleted::dispatch($r, $kons->phase_key, $result);
            $this->phases->closeAndContinue($r->fresh(), $kons->phase_key);
        });
    }

    /**
     * Keluaran tim bertanda lampiran resmi di fase itu ikut hasil resmi (Fitur baris 52): Tim Verifikasi cukup membuat
     * dokumen administrasi, dokumen teknis dari tiap tim otomatis terlampir dan terbaca OPD.
     */
    public static function attachOfficialOutputs(int $requestId, string $phaseKey, Result $result): void
    {
        StageOutput::where('service_request_id', $requestId)->where('official', true)->whereNull('result_id')->whereNull('replaced_at')
            ->whereHas('stage', fn ($q) => $q->where('phase_key', $phaseKey))->update(['result_id' => $result->id]);
    }
}
