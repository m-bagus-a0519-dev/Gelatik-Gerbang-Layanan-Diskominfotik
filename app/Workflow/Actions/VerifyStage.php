<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\BerkasVerified;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/** Tim Verifikasi: berkas lengkap. Klasifikasi memilih tahap opsional fase ini; catatan ikut ke tim (internal). */
class VerifyStage
{
    public function __construct(private StageGuard $guard, private StageScheduler $scheduler) {}

    /** @param  array  $selected  kunci tahap opsional yang dijalankan */
    public function handle(RequestStage $ver, array $selected, ?string $note): void
    {
        DB::transaction(function () use ($ver, $selected, $note) {
            $r = $this->guard->lock($ver);
            $this->guard->type($ver, 'verification');
            $this->guard->status($ver, ['ready', 'in_progress'], 'Berkas tidak sedang menunggu verifikasi.');

            RequestStage::where('service_request_id', $r->id)->where('phase_key', $ver->phase_key)->where('optional', true)->get()
                ->each(fn ($s) => $s->update(['selected' => in_array($s->stage_key, $selected, true)]));
            $ver->update(['status' => 'done', 'completed_at' => now(), 'handover_note' => $note, 'started_at' => $ver->started_at ?? now()]);

            $chosen = RequestStage::where('service_request_id', $r->id)->whereIn('stage_key', $selected)->pluck('name')->implode(', ');
            Activity::log($r, 'verified', 'Berkas dinyatakan lengkap dan diteruskan ke tim.'.($chosen ? " Langkah opsional dipilih: {$chosen}." : ''));
            if ($note) {
                Activity::log($r, 'handover', "Catatan verifikasi untuk tim: {$note}", true);
            }
            BerkasVerified::dispatch($r);
            $this->scheduler->advance($r);
        });
    }
}
