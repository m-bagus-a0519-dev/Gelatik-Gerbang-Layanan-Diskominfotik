<?php

namespace App\Workflow;

use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\ServiceRequest;

/**
 * Menurunkan status permohonan dari keadaan fase dan verifikasi yang sedang berjalan:
 * jeda (fase menunggu OPD), perbaikan (berkas dikembalikan), verifikasi, atau diproses.
 */
class RequestStatusResolver
{
    public function sync(ServiceRequest $r): void
    {
        if ($r->isClosed()) {
            return;
        }
        $status = $this->resolve($r);
        if ($r->status !== $status) {
            $r->update(['status' => $status]);
        }
    }

    public function resolve(ServiceRequest $r): string
    {
        $phase = RequestPhase::where('service_request_id', $r->id)->where('phase_key', $r->current_phase)->first();
        if ($phase?->status === 'waiting_opd') {
            return 'jeda';
        }
        $def = Definition::of($r->version);
        $emergency = ! empty($def->phase((string) $r->current_phase)['verify_always']);
        $ver = RequestStage::where('service_request_id', $r->id)->where('stage_key', Definition::verKey((string) $r->current_phase))->first();

        return match ($ver?->status) {
            'waiting_opd' => 'perbaikan',
            // Darurat: tim teknis sudah bekerja selagi berkas diperiksa.
            'ready', 'in_progress', 'waiting' => $emergency ? 'diproses' : 'verifikasi',
            default => 'diproses',
        };
    }
}
