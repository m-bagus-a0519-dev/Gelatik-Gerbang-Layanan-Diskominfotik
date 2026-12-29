<?php

namespace App\Workflow;

use App\Models\Activity;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Team;
use Illuminate\Support\Carbon;

/**
 * Pengingat titik tunggu (Fitur baris 43 dan 76): permohonan yang menunggu OPD membuka fase berikutnya diingatkan
 * ke OPD setiap remind_days; lewat deadline_days, Tim Verifikasi diberi tahu bahwa permohonan bisa ditutup
 * "tidak dilanjutkan". Nilai per fase di definisi ("wait": {"remind_days", "deadline_days"}), bawaan di config.
 * Dijalankan harian oleh perintah portal:pengingat.
 */
final class WaitReminders
{
    /** @return array{reminded:int, overdue:int} */
    public static function run(): array
    {
        $out = ['reminded' => 0, 'overdue' => 0];
        $waiting = RequestPhase::with('request.version')->where('status', 'waiting_opd')
            ->whereHas('request', fn ($q) => $q->where('status', 'jeda'))->get();
        foreach ($waiting as $phase) {
            $r = $phase->request;
            $def = Definition::of($r->version)->phase($phase->phase_key) ?? [];
            $remind = (int) ($def['wait']['remind_days'] ?? config('workflow.wait.remind_days'));
            $deadline = (int) ($def['wait']['deadline_days'] ?? config('workflow.wait.deadline_days'));
            $since = RequestPhase::where('service_request_id', $r->id)->where('position', $phase->position - 1)->value('completed_at') ?? $phase->created_at;
            $since = Carbon::parse($since);
            $days = (int) $since->diffInDays(now(), true);

            if ($deadline > 0 && $days >= $deadline) {
                if (! $phase->reminded_at || $phase->reminded_at->lt($since->copy()->addDays($deadline))) {
                    Notifier::team(Team::verification()->id, $r, 'Batas waktu titik tunggu lewat',
                        "OPD belum membuka fase \"{$phase->name}\" setelah {$days} hari. Tutup sebagai tidak dilanjutkan bila tidak ada kabar.", 'warning');
                    Activity::log($r, 'wait_overdue', "Batas waktu menunggu fase \"{$phase->name}\" lewat ({$days} hari).", true);
                    $phase->update(['reminded_at' => now()]);
                    $out['overdue']++;
                }

                continue;
            }
            if ($remind > 0 && $days >= $remind && (! $phase->reminded_at || $phase->reminded_at->diffInDays(now(), true) >= $remind)) {
                Notifier::opd($r, "Pengingat: {$phase->name}", "Permohonan {$r->ticket_no} menunggu Anda membuka fase \"{$phase->name}\". Buka halaman permohonan saat Anda siap.", important: true, push: 'Pengingat: permohonan menunggu Anda');
                $phase->update(['reminded_at' => now()]);
                $out['reminded']++;
            }
        }

        // Pengingat untuk langkah minta data OPD; dijalankan sekali sehari, jadi cukup dihitung dari kelipatan harinya.
        $opdStages = RequestStage::with('request.version')->where('type', 'opd')->where('status', 'waiting_opd')
            ->whereHas('request', fn ($q) => $q->whereNotIn('status', ['selesai', 'ditolak', 'dibatalkan', 'tidak_dilanjutkan']))->get();
        foreach ($opdStages as $st) {
            $r = $st->request;
            $def = Definition::of($r->version)->stageDef($st->phase_key, $st->stage_key) ?? [];
            $remind = (int) ($def['wait']['remind_days'] ?? config('workflow.wait.remind_days'));
            $since = Carbon::parse($st->waiting_since ?? $st->started_at ?? $st->created_at);
            $days = (int) $since->diffInDays(now(), true);
            $deadline = (int) ($def['wait']['deadline_days'] ?? config('workflow.wait.deadline_days'));
            if ($deadline > 0 && $days === $deadline) {
                Notifier::team(Team::verification()->id, $r, 'Batas waktu menunggu OPD lewat',
                    "OPD belum mengisi \"{$st->name}\" setelah {$days} hari. Hubungi OPD, atau batalkan permohonan bila tidak ada kabar.", 'warning');
                Activity::log($r, 'wait_overdue', "Batas waktu menunggu OPD mengisi \"{$st->name}\" lewat ({$days} hari).", true);
                $out['overdue']++;
            } elseif ($remind > 0 && $days > 0 && $days % $remind === 0 && ($deadline <= 0 || $days < $deadline)) {
                Notifier::opd($r, "Pengingat: {$st->name}", "Permohonan {$r->ticket_no} menunggu Anda melengkapi formulir \"{$st->name}\".", important: true, push: 'Pengingat: permohonan menunggu Anda');
                $out['reminded']++;
            }
        }

        return $out;
    }
}
