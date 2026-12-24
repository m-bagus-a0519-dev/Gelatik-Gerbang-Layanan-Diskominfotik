<?php

namespace App\Support;

use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\SiteSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\LazyCollection;

/**
 * Perkiraan giliran dan batas "tertahan" per layanan/langkah (docs/14 §8):
 * - Rata-rata durasi per (service_id, stage_key) selama 90 hari terakhir, tanpa waktu menunggu OPD.
 * - Minimal 5 sampel; bila kurang, hanya menampilkan "n langkah lagi" tanpa perkiraan hari/tanggal.
 * - Batas tertahan: baca `stall_days` dari definisi langkah (atau definisi layanan), jatuh ke config('workflow.stalled_days').
 */
final class StageStats
{
    public const CACHE_KEY = 'portal_stage_stats_v2';

    public const MIN_SAMPLES = 5;

    /** Hitung ulang seluruh statistik durasi langkah 90 hari terakhir dan simpan ke cache harian. */
    public static function rebuild(): array
    {
        $rows = RequestStage::query()
            ->join('service_requests', 'service_requests.id', '=', 'request_stages.service_request_id')
            ->where('request_stages.status', 'done')
            ->whereNotNull('request_stages.started_at')
            ->whereNotNull('request_stages.completed_at')
            ->where('request_stages.completed_at', '>=', now()->subDays(90))
            ->get([
                'service_requests.service_id',
                'request_stages.stage_key',
                'request_stages.started_at',
                'request_stages.completed_at',
                'request_stages.opd_wait_seconds',
            ]);

        $grouped = [];
        foreach ($rows as $row) {
            $key = "{$row->service_id}:{$row->stage_key}";
            $grouped[$key][] = WorkingDays::stage($row);
        }

        $stats = [];
        foreach ($grouped as $key => $durations) {
            $count = count($durations);
            $stats[$key] = [
                'count' => $count,
                'avg_days' => $count >= self::MIN_SAMPLES ? round(array_sum($durations) / $count, 1) : null,
            ];
        }

        Cache::put(self::CACHE_KEY, $stats, now()->addHours(26));

        return $stats;
    }

    /** Ambil statistik dari cache (atau bangun sekali bila belum ada). */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(26), fn () => self::rebuild());
    }

    /** Rata-rata hari untuk satu (service_id, stage_key), atau null bila sampel < MIN_SAMPLES. */
    public static function avgDays(int $serviceId, string $stageKey): ?float
    {
        $entry = self::all()["{$serviceId}:{$stageKey}"] ?? null;
        if (! $entry || ($entry['count'] ?? 0) < self::MIN_SAMPLES) {
            return null;
        }

        return $entry['avg_days'];
    }

    /**
     * Perkiraan giliran untuk tahap berstatus waiting:
     * hitung berapa langkah aktif/waiting di depannya pada permohonan yang sama;
     * bila semua langkah di depan punya ≥5 sampel, sertakan `estimate_days` & label "perkiraan".
     *
     * @return array{steps_ahead: int, estimate_days: float|null, label: string}
     */
    public static function estimateForWaiting(RequestStage $stage): array
    {
        $req = $stage->relationLoaded('request') ? $stage->request : $stage->request()->with('stages')->first();
        if (! $req) {
            return ['steps_ahead' => 0, 'estimate_days' => null, 'label' => 'Segera dimulai'];
        }
        $stages = $req->relationLoaded('stages') ? $req->stages : $req->stages()->get();
        $ahead = $stages->filter(fn (RequestStage $s) => $s->phase_key === $stage->phase_key
            && $s->id < $stage->id
            && in_array($s->status, ['ready', 'in_progress', 'waiting_opd', 'review', 'waiting'], true));

        $stepsAhead = max(1, $ahead->count());
        $totalDays = 0.0;
        $hasAll = $ahead->isNotEmpty();
        foreach ($ahead as $s) {
            $avg = self::avgDays($req->service_id, $s->stage_key);
            if ($avg === null) {
                $hasAll = false;
                break;
            }
            $totalDays += $avg;
        }

        $est = $hasAll ? max(0.5, round($totalDays, 1)) : null;
        $label = $est !== null
            ? "{$stepsAhead} langkah lagi · perkiraan ±{$est} hari kerja"
            : "{$stepsAhead} langkah lagi";

        return ['steps_ahead' => $stepsAhead, 'estimate_days' => $est, 'label' => $label];
    }

    /**
     * Batas "tertahan" (dalam hari kerja) untuk satu langkah pada permohonan:
     * cek `stall_days` pada definisi langkah di versi layanan, lalu `stall_days` tingkat definisi,
     * lalu `services.stall_days` (berlaku tanpa menerbitkan ulang), jatuh ke bawaan portal.
     */
    public static function stallDaysFor(ServiceRequest $r, ?RequestStage $stage = null): int
    {
        $default = $r->service?->stall_days ?: self::defaultStallDays();
        $def = $r->version?->definition ?? [];

        if ($stage) {
            foreach ($def['phases'] ?? [] as $phase) {
                foreach (array_merge($phase['stages'] ?? [], $phase['gap_stages'] ?? []) as $s) {
                    if (($s['key'] ?? null) === $stage->stage_key && isset($s['stall_days']) && is_numeric($s['stall_days']) && (int) $s['stall_days'] > 0) {
                        return (int) $s['stall_days'];
                    }
                }
            }
        }

        if (isset($def['stall_days']) && is_numeric($def['stall_days']) && (int) $def['stall_days'] > 0) {
            return (int) $def['stall_days'];
        }

        return $default;
    }

    /**
     * Apakah permohonan sudah melewati batas tertahan langkah aktifnya (docs/17 §1.3).
     * Untuk cabang paralel: periksa SEMUA langkah aktif non-waiting_opd agar cabang macet
     * tidak tertutup oleh cabang lain yang kebetulan sedang menunggu OPD.
     */
    public static function isStalled(ServiceRequest $r): bool
    {
        if (in_array($r->status, array_merge(ServiceRequest::CLOSED, ['draft']), true)) {
            return false;
        }
        $activeStages = $r->relationLoaded('stages')
            ? $r->stages->filter(fn ($s) => $s->isActive())->values()
            : $r->stages()->whereIn('status', ['ready', 'in_progress', 'waiting_opd', 'review'])->get();

        // Semua langkah aktif sedang menunggu OPD -> bukan keterlambatan tim.
        $nonOpd = $activeStages->filter(fn ($s) => $s->status !== 'waiting_opd')->values();
        if ($activeStages->isNotEmpty() && $nonOpd->isEmpty()) {
            return false;
        }

        // Cek tiap langkah aktif tim: jika ada satu saja yang melewati batas tertahannya -> tertahan.
        foreach ($nonOpd as $stage) {
            if (self::stageStalled($stage, $r)) {
                return true;
            }
        }

        // Fallback saat belum ada langkah aktif (mis. masa jeda tanpa waiting_opd): cek updated_at permohonan.
        if ($nonOpd->isEmpty()) {
            if ($r->status === 'jeda' || $r->status === 'perbaikan') {
                return false;
            }
            $limit = self::stallDaysFor($r, null);

            return $r->updated_at !== null && $r->updated_at->lt(WorkingDays::ago($limit));
        }

        return false;
    }

    /**
     * Permohonan tertahan dari kueri ini, dibaca bertahap. Batas terkecil 1 hari kerja, jadi yang bergerak sesudah itu
     * sudah disaring basis data; sisanya diperiksa isStalled().
     *
     * @return LazyCollection<int, ServiceRequest>
     */
    public static function stalled(Builder $q): LazyCollection
    {
        $edge = WorkingDays::ago(1);
        $working = ['ready', 'in_progress', 'review'];

        return $q->whereNotIn('status', [...ServiceRequest::CLOSED, 'draft'])
            ->where(fn ($w) => $w->whereHas('stages', fn ($s) => $s->whereIn('status', $working)->where('updated_at', '<', $edge))
                ->orWhere(fn ($n) => $n->where('updated_at', '<', $edge)->whereDoesntHave('stages', fn ($s) => $s->whereIn('status', $working))))
            ->lazy(100)->filter(fn (ServiceRequest $r) => self::isStalled($r));
    }

    /** Batas bawaan portal yang diatur superadmin. */
    public static function defaultStallDays(): int
    {
        return max(1, (int) SiteSetting::read('stalled_days', (string) config('workflow.stalled_days', 3)));
    }

    /** Satu langkah melewati batasnya. Waktu menunggu OPD bukan keterlambatan tim. */
    public static function stageStalled(RequestStage $s, ServiceRequest $r): bool
    {
        return in_array($s->status, ['ready', 'in_progress', 'review'], true) && $s->updated_at !== null
            && $s->updated_at->lt(WorkingDays::ago(self::stallDaysFor($r, $s)));
    }

    /**
     * Perkiraan sisa waktu untuk OPD (docs/14 §1): jumlah rata-rata semua langkah yang belum selesai di bagian berjalan.
     * Null bila ada langkah yang sampelnya kurang atau permohonan sedang menunggu OPD.
     */
    public static function remainingLabel(ServiceRequest $r): ?string
    {
        if (in_array($r->status, [...ServiceRequest::CLOSED, 'draft', 'jeda', 'perbaikan'], true)) {
            return null;
        }
        $left = $r->stages->filter(fn (RequestStage $s) => $s->phase_key === $r->current_phase && ($s->isActive() || $s->status === 'waiting'));
        $avg = $left->map(fn (RequestStage $s) => self::avgDays($r->service_id, $s->stage_key));
        if ($left->isEmpty() || $avg->contains(null) || $left->contains('status', 'waiting_opd')) {
            return null;
        }

        return 'Perkiraan selesai ±'.max(1, (int) ceil($avg->sum())).' hari kerja lagi';
    }

    /** Ambil langkah aktif non-waiting_opd yang paling lama tidak bergerak pada permohonan ini. */
    public static function mostStalledStage(ServiceRequest $r): ?RequestStage
    {
        $stages = $r->relationLoaded('stages')
            ? $r->stages->filter(fn ($s) => $s->isActive() && $s->status !== 'waiting_opd')
            : $r->stages()->whereIn('status', ['ready', 'in_progress', 'review'])->get();

        return $stages->sortBy('updated_at')->first();
    }
}
