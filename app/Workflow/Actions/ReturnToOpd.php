<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\BerkasReturned;
use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\AnswerRepair;
use App\Workflow\CardService;
use App\Workflow\RequestStatusResolver;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/**
 * Berkas belum lengkap: dikembalikan ke OPD lewat kartu sistem "perbaikan". Tahap tim yang sedang
 * berjalan paralel tetap jalan tetapi diberi pemberitahuan (notice) agar bisa memilih lanjut/kembalikan.
 */
class ReturnToOpd
{
    public function __construct(private StageGuard $guard, private CardService $cards, private RequestStatusResolver $status) {}

    /**
     * @param  list<string>  $fields  jawaban yang harus diganti (ref dari AnswerRepair::offer); kosong = OPD menjawab bebas
     * @param  ?RequestStage  $by  langkah tim yang mengembalikan lewat Tim Verifikasi; null = Tim Verifikasi sendiri
     */
    public function handle(RequestStage $ver, string $note, bool $requireFile = false, array $fields = [], ?RequestStage $by = null): void
    {
        DB::transaction(function () use ($ver, $note, $requireFile, $fields, $by) {
            $r = $this->guard->lock($ver);
            $this->guard->type($ver, 'verification');
            $this->guard->status($ver, ['ready', 'in_progress'], 'Berkas tidak sedang menunggu verifikasi.');

            CardService::setStatus($ver, 'waiting_opd', ['started_at' => $ver->started_at ?? now()]);
            $general = array_map(fn ($c) => $c['type'] === 'upload' ? ['required' => $requireFile] + $c : $c, config('workflow.system_cards.perbaikan.components'));
            $components = $fields ? AnswerRepair::form($r, $by ?? $ver, $fields, $general) : $general;
            $this->cards->system($r, $ver, 'perbaikan', [], ['message' => $by ? "Dikembalikan oleh {$by->team->name}: {$note}" : $note, 'components' => $components]);
            $running = RequestStage::where('service_request_id', $r->id)->where('type', 'team')->whereIn('status', StageGuard::ACTIVE)->get();
            $running->each(fn ($s) => $s->update(['notice' => 'berkas_dikembalikan']));

            Activity::log($r, 'returned_to_opd', ($by ? "{$by->team->name} mengembalikan berkas ke OPD: " : 'Berkas dikembalikan ke OPD: ').$note);
            $this->status->sync($r);
            BerkasReturned::dispatch($r, $note, $running, $by);
        });
    }
}
