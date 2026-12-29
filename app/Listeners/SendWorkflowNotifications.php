<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Events\Workflow\BerkasReturned;
use App\Events\Workflow\BerkasVerified;
use App\Events\Workflow\CardResponded;
use App\Events\Workflow\CardShown;
use App\Events\Workflow\ClarificationRequested;
use App\Events\Workflow\PartResolved;
use App\Events\Workflow\PhaseAwaitingOpd;
use App\Events\Workflow\PhaseCompleted;
use App\Events\Workflow\RequestCancelled;
use App\Events\Workflow\RequestRejected;
use App\Events\Workflow\ReviewRequested;
use App\Events\Workflow\ReviewResolved;
use App\Events\Workflow\StageBecameReady;
use App\Models\Team;
use App\Models\User;
use App\Workflow\Actions\CloseByTeam;
use App\Workflow\Notifier;
use App\Workflow\StageParts;

/**
 * Semua notifikasi web dari mesin alur ada di sini: satu method per event, berisi siapa yang diberi tahu
 * dan isi pesannya. Pengiriman ke perangkat dan email diurus App\Push.
 */
class SendWorkflowNotifications
{
    public function handleStageReady(StageBecameReady $e): void
    {
        $s = $e->stage;
        if (CloseByTeam::applies($s)) {
            return; // fase ditutup oleh tim; Tim Verifikasi tidak perlu mengonsolidasi
        }
        [$title, $body] = match (true) {
            $s->type === 'consolidation' => ['Siap kirim hasil akhir', 'Semua langkah selesai. Susun dan kirim hasil akhir.'],
            $s->type === 'verification' => ['Berkas masuk', "Langkah \"{$s->name}\" siap dikerjakan."],
            (bool) $s->gap => ['Tugas di masa jeda', "Langkah \"{$s->name}\" bisa dikerjakan selama OPD menyiapkan bagian berikutnya."],
            default => ['Tugas baru siap', "Langkah \"{$s->name}\" siap dikerjakan."],
        };
        Notifier::team($s->team_id, $e->request, $title, $body, important: true);
    }

    public function handleBerkasVerified(BerkasVerified $e): void
    {
        Notifier::opd($e->request, 'Berkas lengkap', 'Berkas Anda lengkap dan sedang dikerjakan tim.', 'success');
    }

    public function handleBerkasReturned(BerkasReturned $e): void
    {
        $who = $e->by?->team->name ?? 'Tim Verifikasi';
        foreach ($e->runningStages->where('id', '!=', $e->by?->id) as $s) {
            Notifier::team($s->team_id, $e->request, 'Berkas dikembalikan ke OPD', $who.' mengembalikan berkas. Anda bisa melanjutkan atau ikut mengembalikan.', 'warning');
        }
        Notifier::opd($e->request, 'Perlu perbaikan berkas', $e->by ? "{$who}: {$e->note}" : $e->note, 'warning', important: true);
    }

    public function handleRejected(RequestRejected $e): void
    {
        Notifier::opd($e->request, 'Permohonan ditolak', $e->reason, 'danger', important: true);
        // Akun tidak dinonaktifkan otomatis: admin website yang memeriksa dan memutuskan (docs/18 §3).
        if ($e->invalidIdentity && $e->request->user) {
            Notifier::users(User::where('role', Role::AdminWeb->value)->where('is_active', true)->get(), $e->request, 'Identitas pemohon diragukan',
                "Tim Verifikasi menolak permohonan ini karena identitas {$e->request->user->name} tidak sah. Periksa akunnya.", 'warning');
        }
    }

    public function handleCancelled(RequestCancelled $e): void
    {
        Notifier::team(Team::verification()->id, $e->request, 'Permohonan dibatalkan', $e->reason, 'danger');
        foreach ($e->teamIds as $teamId) {
            Notifier::team($teamId, $e->request, 'Permohonan dibatalkan', 'Tugas Anda untuk permohonan ini dihentikan.', 'danger');
        }
        Notifier::opd($e->request, 'Permohonan dibatalkan', $e->reason, 'danger');
    }

    public function handleCardShown(CardShown $e): void
    {
        if ($e->isMessage) {
            Notifier::opd($e->request, $e->card->title, (string) $e->card->message, push: 'Pesan dari tim');

            return;
        }
        $title = $e->card->kind === 'request' ? 'Formulir perlu diisi' : 'Informasi dari tim';
        Notifier::opd($e->request, $title, "{$e->card->title} — {$e->stage->team->name}", important: $e->card->kind === 'request');
    }

    public function handleCardResponded(CardResponded $e): void
    {
        $stage = $e->card->stage;
        if (! $stage || $e->card->purpose === 'opening') {
            return;
        }
        [$title, $body] = match ($e->card->purpose) {
            'perbaikan' => ['Perbaikan berkas masuk', 'OPD sudah mengirim perbaikan berkas.'],
            'tanya_opd' => ['Klarifikasi OPD masuk', 'OPD menjawab klarifikasi. Selesaikan tinjauan ulang.'],
            default => ['Formulir direspons OPD', $e->card->title],
        };
        Notifier::team($stage->team_id, $e->request, $title, $body);
    }

    public function handleReviewRequested(ReviewRequested $e): void
    {
        Notifier::team($e->target->team_id, $e->request, 'Perlu ditinjau ulang', "{$e->from->team->name}: {$e->note}", 'warning');
    }

    public function handleReviewResolved(ReviewResolved $e): void
    {
        if ($e->from) {
            Notifier::team($e->from->team_id, $e->request, 'Tinjauan ulang dijawab', "{$e->target->team->name}: {$e->label}. {$e->note}");
        }
    }

    public function handleClarification(ClarificationRequested $e): void
    {
        Notifier::opd($e->request, 'Perlu klarifikasi', $e->note, 'warning', important: true);
    }

    public function handlePhaseCompleted(PhaseCompleted $e): void
    {
        Notifier::opd($e->request, 'Hasil akhir tersedia', "{$e->result->title} bisa diunduh di halaman permohonan.", 'success', important: true);
    }

    public function handleAwaitingOpd(PhaseAwaitingOpd $e): void
    {
        Notifier::opd($e->request, 'Lanjutkan permohonan', ($e->phase['opening_card']['title'] ?? 'Lanjutkan permohonan').' saat Anda siap.', important: true);
    }

    /** Yang ditunjuk untuk bagian itu dan koordinator tim diberi tahu (pelaku tidak). */
    public function handlePartResolved(PartResolved $e): void
    {
        $designated = StageParts::designated($e->stage, $e->part)->merge(StageParts::designated($e->stage, null));
        $verb = $e->skipped ? 'dilewati' : 'selesai';
        Notifier::users($designated->merge(StageParts::coordinators($e->stage))->unique('id'), $e->request, "Bagian {$verb}", "\"{$e->part->name}\" pada \"{$e->stage->name}\" {$verb}.");
    }
}
