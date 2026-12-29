<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\User;
use App\Workflow\CardService;
use App\Workflow\Notifier;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/**
 * Tim menutup kartu permintaan yang belum dijawab OPD (OPD tidak merespons, kartu salah kirim, data sudah diterima
 * lewat jalur lain). Tanpa ini "Tandai selesai" bisa terkunci selamanya. Kartu perbaikan berkas dan pembuka fase
 * tidak bisa ditutup di sini: keduanya punya alur sendiri (tolak/batalkan permohonan, atau menunggu OPD).
 */
class CloseCard
{
    public function __construct(private StageGuard $guard, private CardService $cards) {}

    public function handle(CardInstance $ci, string $reason, User $user): void
    {
        DB::transaction(function () use ($ci, $reason, $user) {
            $r = $this->guard->lockRequest($ci->service_request_id);
            $ci->refresh();
            if ($ci->status !== 'open' || $ci->kind !== 'request') {
                $this->guard->fail('card', 'Formulir ini sudah dijawab atau sudah ditutup.');
            }
            if (in_array($ci->purpose, ['perbaikan', 'opening'], true) || ! $ci->stage) {
                $this->guard->fail('card', 'Formulir ini tidak bisa ditutup dari sini.');
            }
            $ci->update(['status' => 'closed', 'close_reason' => $reason, 'closed_by' => $user->id, 'closed_at' => now()]);

            $stage = $ci->stage;
            $who = $user->isSuperadmin() && ! in_array($stage->team_id, $user->teamScopeIds(), true)
                ? "superadmin {$user->name} untuk {$stage->team->name}"
                : $user->name;
            Activity::log($r, 'card_closed', "Formulir \"{$ci->title}\" ditutup oleh {$who} tanpa jawaban OPD. Alasan: {$reason}");
            // Pertanyaan tinjauan ulang yang ditutup kembali ke tim untuk diputuskan, sama seperti saat OPD menjawab.
            $ci->purpose === 'tanya_opd' ? $stage->update(['status' => 'review']) : $this->cards->syncWaitingOpd($stage);
            Notifier::opd($r, "Formulir ditutup: {$ci->title}", "Tim tidak lagi menunggu jawaban Anda untuk formulir ini. Alasan: {$reason}", push: 'Formulir ditutup tim');
        });
    }
}
