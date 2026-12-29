<?php

namespace App\Workflow;

use App\Models\CardInstance;
use App\Models\RequestItem;
use App\Models\RequestStage;
use App\Models\Result;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Workflow\Actions;
use Illuminate\Http\UploadedFile;

/**
 * Satu-satunya pintu untuk mengubah status permohonan, fase, tahap, dan kartu.
 * Kelas ini sengaja tipis: setiap method meneruskan ke satu kelas tindakan di app/Workflow/Actions.
 * Controller web, API mobile kelak, seeder, dan tes memanggil method di sini, bukan kelas tindakan langsung.
 *
 * Status tahap: waiting → ready → in_progress ⇄ waiting_opd → done; skipped; review; stopped.
 */
class WorkflowEngine
{
    // OPD
    public function submit(ServiceRequest $r, array $items = [], array $cardResponses = [], array $files = []): ServiceRequest
    {
        return app(Actions\SubmitRequest::class)->handle($r, $items, $cardResponses, $files);
    }

    /**
     * @param  ?User  $user  null = dijawab pemohon tanpa akun lewat bot (docs/21)
     * @param  array  $items  item kebutuhan yang dipilih OPD saat membuka fase: [{package_item_id, stage_key, data}]
     */
    public function respondCard(CardInstance $ci, array $values, array $files, ?User $user, array $items = []): void
    {
        app(Actions\RespondCard::class)->handle($ci, $values, $files, $user, $items);
    }

    public function closeCard(CardInstance $ci, string $reason, User $user): void
    {
        app(Actions\CloseCard::class)->handle($ci, $reason, $user);
    }

    public function cancel(ServiceRequest $r, string $reason): void
    {
        app(Actions\CancelRequest::class)->handle($r, $reason);
    }

    // Tim Verifikasi
    public function verify(RequestStage $ver, array $selected = [], ?string $note = null): void
    {
        app(Actions\VerifyStage::class)->handle($ver, $selected, $note);
    }

    public function returnToOpd(RequestStage $ver, string $note, bool $requireFile = false, array $fields = []): void
    {
        app(Actions\ReturnToOpd::class)->handle($ver, $note, $requireFile, $fields);
    }

    public function reject(RequestStage $ver, string $reason, bool $invalidIdentity = false): void
    {
        app(Actions\RejectRequest::class)->handle($ver, $reason, $invalidIdentity);
    }

    public function consolidate(RequestStage $kons, string $title, ?UploadedFile $file, ?string $link, ?string $note): void
    {
        app(Actions\Consolidate::class)->handle($kons, $title, $file, $link, $note);
    }

    // Tim layanan
    public function accept(RequestStage $s): void
    {
        app(Actions\AcceptStage::class)->handle($s);
    }

    public function reassign(RequestStage $s, User $to): void
    {
        app(Actions\ReassignStage::class)->handle($s, $to);
    }

    public function showCard(RequestStage $s, int $cardId, ?string $message): CardInstance
    {
        return app(Actions\ShowCard::class)->handle($s, $cardId, $message);
    }

    public function messageOpd(RequestStage $s, string $message, bool $needsReply, array $fields = []): CardInstance
    {
        return app(Actions\MessageOpd::class)->handle($s, $message, $needsReply, $fields);
    }

    public function decideItem(RequestItem $item, RequestStage $s, string $decision, ?string $note): void
    {
        app(Actions\DecideItem::class)->handle($item, $s, $decision, $note);
    }

    /** @param  array  $outputs  [kunci keluaran => UploadedFile|tautan] */
    public function complete(RequestStage $s, ?string $note, string $infoStatus = 'berhasil', ?string $infoMessage = null, array $outputs = []): void
    {
        app(Actions\CompleteStage::class)->handle($s, $note, $infoStatus, $infoMessage, $outputs);
    }

    /** Selesaikan satu bagian sub-tim; tugas selesai otomatis bila semua bagian selesai. */
    public function completePart(RequestStage $s, string $partKey, array $outputs = [], ?string $note = null): void
    {
        app(Actions\CompletePart::class)->handle($s, $partKey, $outputs, $note);
    }

    public function skipPart(RequestStage $s, string $partKey, string $reason): void
    {
        app(Actions\SkipPart::class)->handle($s, $partKey, $reason);
    }

    /** Koordinator melewati langkah opsional (docs/09 poin 3), wajib alasan. */
    public function skipStage(RequestStage $s, string $reason): void
    {
        app(Actions\SkipStage::class)->handle($s, $reason);
    }

    /** @param  int[]  $userIds */
    public function designate(RequestStage $s, ?string $partKey, array $userIds): void
    {
        app(Actions\DesignateStage::class)->handle($s, $partKey, $userIds);
    }

    public function saveDraft(RequestStage $s, ?string $partKey, array $data): void
    {
        app(Actions\SaveDraft::class)->handle($s, $partKey, $data);
    }

    public function sendBack(RequestStage $s, string $targetKey, string $note, array $fields = []): void
    {
        app(Actions\SendBackForReview::class)->handle($s, $targetKey, $note, $fields);
    }

    public function resolveReview(RequestStage $target, string $decision, string $note, array $outputs = []): void
    {
        app(Actions\ResolveReview::class)->handle($target, $decision, $note, $outputs);
    }

    public function dismissNotice(RequestStage $s): void
    {
        app(Actions\DismissNotice::class)->handle($s);
    }

    /** Fase dengan penutupan oleh tim: tutup tanpa konsolidasi Tim Verifikasi (dipanggil listener). */
    public function closeByTeam(RequestStage $kons): void
    {
        app(Actions\CloseByTeam::class)->handle($kons);
    }

    public function reissueResult(Result $old, string $title, ?UploadedFile $file, ?string $link, string $reason): Result
    {
        return app(Actions\ReissueResult::class)->handle($old, $title, $file, $link, $reason);
    }

    public function closeNotContinued(ServiceRequest $r, string $reason): void
    {
        app(Actions\CloseNotContinued::class)->handle($r, $reason);
    }

    // Bacaan (tanpa mengubah data)
    public function definition(ServiceRequest $r): Definition
    {
        return Definition::of($r->version);
    }

    public function stage(ServiceRequest $r, string $key, bool $fail = true): ?RequestStage
    {
        $q = RequestStage::where('service_request_id', $r->id)->where('stage_key', $key);

        return $fail ? $q->firstOrFail() : $q->first();
    }

    /** Tahap-tahap yang menjadi syarat tahap $s (tujuan yang sah untuk "kembalikan"). */
    public function ancestors(ServiceRequest $r, RequestStage $s): array
    {
        return app(StageScheduler::class)->ancestors($r, $s);
    }
}
