<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\CardShown;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Workflow\CardService;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Pesan teknis langsung dari tim ke OPD (kartu sistem pesan_balasan atau pesan_info). Diawasi Tim Verifikasi. */
class MessageOpd
{
    public function __construct(private StageGuard $guard, private CardService $cards) {}

    public function handle(RequestStage $s, string $message, bool $needsReply): CardInstance
    {
        return DB::transaction(function () use ($s, $message, $needsReply) {
            $r = $this->guard->lock($s);
            $this->guard->type($s, 'team');
            // Boleh sebelum mulai: tim memeriksa bahan dulu, lalu meminta yang kurang. Langkahnya tetap "siap" sampai dimulai.
            $this->guard->active($s);

            $ci = $needsReply
                ? $this->cards->system($r, $s, 'pesan_balasan', ['team' => $s->team->name], ['message' => $message])
                : $this->cards->system($r, $s, 'pesan_info', ['team' => $s->team->name], ['message' => $message, 'info_status' => 'berhasil']);
            Activity::log($r, 'message', "{$s->team->name} mengirim pesan teknis ke OPD.");
            $this->cards->syncWaitingOpd($s);
            CardShown::dispatch($r, $s, $ci, true);

            return $ci;
        });
    }
}
