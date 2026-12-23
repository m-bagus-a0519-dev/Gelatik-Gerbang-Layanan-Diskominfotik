<?php

namespace Modules\Agent\Support;

use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\StageStats;
use Illuminate\Support\Collection;

/**
 * Kondisi satu permohonan tanpa isinya (docs/23 §2): judul, tiket, OPD, pemohon, posisi langkah, lama berjalan, dan tanda
 * masalah. Isian, kontak, berkas, isi teguran, catatan internal, dan alasan penolakan tidak pernah disertakan.
 */
final class Condition
{
    public const WITH = ['service', 'opd', 'user', 'phases', 'stages.team', 'stages.assignee', 'version'];

    /** @param Collection<int, ServiceRequest> $rows */
    public static function rows(Collection $rows, User $u): array
    {
        $scolded = $u->role === Role::Opd ? collect() : Inquiry::whereIn('service_request_id', $rows->pluck('id'))->whereNull('answer')->pluck('service_request_id')->flip();

        return $rows->map(fn (ServiceRequest $r) => self::row($r, $u, $scolded->has($r->id)))->values()->all();
    }

    private static function row(ServiceRequest $r, User $u, bool $scolded): array
    {
        $active = $r->stages->filter->isActive()->values();

        return [
            'tiket' => $r->ticket_no, 'judul' => $r->title, 'layanan' => $r->service->name, 'opd' => $r->opd->name, 'pemohon' => $r->applicantName(),
            'status' => $r->statusLabel(), 'kemajuan_persen' => $r->progress(),
            'langkah_sekarang' => $active->map(fn ($s) => array_filter(['nama' => $s->name, 'tim' => $s->team->name, 'keadaan' => $s::STATUS_LABELS[$s->status] ?? $s->status,
                'sejak' => ($s->started_at ?? $s->updated_at)?->timezone('Asia/Jakarta')->toDateString(),
                // OPD tidak melihat nama petugas, sama dengan di web.
                'petugas' => $u->role === Role::Opd ? null : $s->assignee?->name]))->all(),
            'berjalan_hari' => $r->submitted_at ? (int) $r->submitted_at->diffInDays($r->completed_at ?? now(), true) : null,
            'tanda' => self::flags($r, $scolded),
            'url' => url("/permohonan/{$r->id}"),
        ];
    }

    /** @return list<string> */
    public static function flags(ServiceRequest $r, bool $scolded): array
    {
        if ($r->isClosed()) {
            return [];
        }

        return array_values(array_filter([
            StageStats::isStalled($r) ? 'tertahan melewati batas' : null,
            $r->status === 'perbaikan' ? 'berkas dikembalikan ke OPD' : null,
            $r->status === 'jeda' || $r->stages->contains('status', 'waiting_opd') ? 'menunggu OPD' : null,
            $r->stages->contains('status', 'review') ? 'ditinjau ulang' : null,
            $scolded ? 'ada pertanyaan atau teguran yang belum dijawab' : null,
        ]));
    }
}
