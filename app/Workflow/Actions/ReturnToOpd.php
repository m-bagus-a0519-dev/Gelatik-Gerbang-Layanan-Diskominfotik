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

    /** @param  list<string>  $fields  jawaban yang harus diganti (ref dari AnswerRepair::offer); kosong = OPD menjawab bebas */
    public function handle(RequestStage $ver, string $note, bool $requireFile = false, array $fields = []): void
    {
        DB::transaction(function () use ($ver, $note, $requireFile, $fields) {
            $r = $this->guard->lock($ver);
            $this->guard->type($ver, 'verification');
            $this->guard->status($ver, ['ready', 'in_progress'], 'Berkas tidak sedang menunggu verifikasi.');

            if (array_diff($fields, array_column(AnswerRepair::offer($r, $ver), 'ref'))) {
                $this->guard->fail('fields', 'Isian yang dipilih tidak ada di permohonan ini. Muat ulang halaman, lalu pilih lagi.');
            }

            CardService::setStatus($ver, 'waiting_opd', ['started_at' => $ver->started_at ?? now()]);
            $general = config('workflow.system_cards.perbaikan.components');
            $components = $fields
                ? [...AnswerRepair::components($r, $ver, $fields), ...array_map(fn ($c) => ['required' => false] + $c, array_filter($general, fn ($c) => $c['type'] !== 'upload'))]
                : array_map(fn ($c) => $c['type'] === 'upload' ? ['required' => $requireFile] + $c : $c, $general);
            $this->cards->system($r, $ver, 'perbaikan', [], ['message' => $note, 'components' => $components]);
            $running = RequestStage::where('service_request_id', $r->id)->where('type', 'team')->whereIn('status', StageGuard::ACTIVE)->get();
            $running->each(fn ($s) => $s->update(['notice' => 'berkas_dikembalikan']));

            Activity::log($r, 'returned_to_opd', "Berkas dikembalikan ke OPD: {$note}");
            $this->status->sync($r);
            BerkasReturned::dispatch($r, $note, $running);
        });
    }
}
