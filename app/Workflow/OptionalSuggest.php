<?php

namespace App\Workflow;

use App\Models\CardInstance;
use App\Models\FeatureSwitch;
use App\Models\ServiceRequest;

/**
 * Tahap opsional yang mengikuti satu isian ya/tidak di kartu layanan (Fitur baris 50), mis. "Hosting di pusat data"
 * menentukan Deployment. Definisi tahap: "optional_field": "kunciKartu.kunciIsian". Hasilnya hanya saran pilihan awal;
 * Tim Verifikasi tetap bisa mengubahnya saat klasifikasi. Layanan darurat memakai saran ini langsung.
 */
final class OptionalSuggest
{
    /** true/false dari jawaban OPD, atau null bila tahap tidak dikaitkan ke isian atau isian belum dijawab. */
    public static function for(ServiceRequest $r, array $stageDef): ?bool
    {
        if (! FeatureSwitch::enabled('opsional_ikut_isian') || empty($stageDef['optional_field']) || ! str_contains($stageDef['optional_field'], '.')) {
            return null;
        }
        [$card, $key] = explode('.', $stageDef['optional_field'], 2);
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'service')->where('service_card_key', $card)->latest('id')->first();
        $v = $ci?->responses[$key] ?? null;

        return is_bool($v) ? $v : null;
    }

    /** Saran untuk tahap opsional berdasarkan kunci tahap. */
    public static function forKey(ServiceRequest $r, string $stageKey): ?bool
    {
        $def = collect(Definition::of($r->version)->allTeamStages())->firstWhere('key', $stageKey);

        return $def ? self::for($r, $def) : null;
    }
}
