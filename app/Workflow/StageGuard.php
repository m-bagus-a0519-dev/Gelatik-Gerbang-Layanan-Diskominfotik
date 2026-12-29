<?php

namespace App\Workflow;

use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use Illuminate\Validation\ValidationException;

/**
 * Pemeriksaan defensif sebelum tindakan: kunci baris permohonan, permohonan masih terbuka, jenis dan
 * status tahap sesuai. Semua penolakan dilempar sebagai ValidationException agar tampil sebagai pesan.
 */
class StageGuard
{
    public const ACTIVE = ['ready', 'in_progress', 'waiting_opd'];

    public const STARTED = ['in_progress', 'waiting_opd'];

    /** Kunci permohonan pemilik tahap (FOR UPDATE), pastikan masih terbuka, segarkan tahap. */
    public function lock(RequestStage $s): ServiceRequest
    {
        $r = $this->lockRequest($s->service_request_id);
        $s->refresh();

        return $r;
    }

    public function lockRequest(int $id): ServiceRequest
    {
        $r = ServiceRequest::lockForUpdate()->findOrFail($id);
        if ($r->isClosed()) {
            $this->fail('stage', 'Permohonan sudah ditutup.');
        }

        return $r;
    }

    public function type(RequestStage $s, string $type): void
    {
        if ($s->type !== $type) {
            $this->fail('stage', 'Tindakan tidak sesuai jenis langkah.');
        }
    }

    /** Tahap siap atau sedang dikerjakan. */
    public function active(RequestStage $s): void
    {
        $this->status($s, self::ACTIVE, 'Langkah ini tidak sedang aktif.');
    }

    /** Tahap sudah dimulai (bukan sekadar siap). */
    public function started(RequestStage $s, string $message = 'Mulai kerjakan langkah ini lebih dulu.'): void
    {
        $this->status($s, self::STARTED, $message);
    }

    public function status(RequestStage $s, array $allowed, string $message): void
    {
        if (! in_array($s->status, $allowed, true)) {
            $this->fail('stage', $message);
        }
    }

    public function noOpenRequestCards(RequestStage $s): void
    {
        if (CardInstance::where('request_stage_id', $s->id)->where('kind', 'request')->where('status', 'open')->exists()) {
            $this->fail('stage', 'Masih ada formulir yang belum direspons OPD.');
        }
    }

    public function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
