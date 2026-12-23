<?php

namespace App\Workflow;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\StageStats;

/** Mengabari pengawas saat satu langkah melewati batas tertahan, sekali per langkah (docs/14 §4). Dijalankan tiap hari kerja. */
final class StallNotices
{
    /** @return int jumlah langkah yang dikabarkan */
    public static function run(): int
    {
        $supervisors = User::where('is_active', true)->with('supervisionScopes', 'memberships')->get()
            ->filter(fn (User $u) => $u->isSupervisor() && ! $u->isSuperadmin());
        $n = 0;
        $open = ServiceRequest::with(['service', 'version', 'stages.team'])->whereNotIn('status', [...ServiceRequest::CLOSED, 'draft'])->get();
        foreach ($open as $r) {
            foreach ($r->stages as $s) {
                if ($s->stall_notified_at !== null || ! StageStats::stageStalled($s, $r)) {
                    continue;
                }
                $watching = $supervisors->filter(fn (User $u) => $u->hasAllTeamSupervision() || in_array($s->team_id, $u->supervisedTeamIds(), true));
                Notifier::users($watching, $r, 'Permohonan tertahan', "Langkah \"{$s->name}\" di {$s->team->name} melewati batas ".StageStats::stallDaysFor($r, $s).' hari kerja.', 'warning');
                // Tanpa mengubah updated_at: kolom itu dipakai menghitung lama tertahan.
                $s->newQuery()->whereKey($s->id)->toBase()->update(['stall_notified_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}
