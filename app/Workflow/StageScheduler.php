<?php

namespace App\Workflow;

use App\Events\Workflow\CardShown;
use App\Events\Workflow\StageBecameReady;
use App\Models\Activity;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\ServiceRequest;

/**
 * Penjadwal tahap: memajukan tahap "menunggu" menjadi "siap" (atau "menunggu OPD" untuk tahap cabang OPD)
 * bila semua syarat "after"-nya selesai, melewati tahap opsional yang tidak dipilih, dan menelusuri tahap syarat.
 */
class StageScheduler
{
    public function __construct(private RequestStatusResolver $status, private CardService $cards) {}

    /** Majukan tahap di fase berjalan sampai tidak ada lagi yang berubah, lalu perbarui status permohonan. */
    public function advance(ServiceRequest $r): void
    {
        $r->refresh();
        if ($r->isClosed()) {
            return;
        }
        $phase = RequestPhase::where('service_request_id', $r->id)->where('phase_key', $r->current_phase)->first();
        if ($phase?->status === 'open') {
            while ($this->advanceOnce($r, $r->current_phase)) {
                // ulangi: tahap yang baru selesai/dilewati bisa membuka tahap lain
            }
        }
        $this->status->sync($r);
    }

    private function advanceOnce(ServiceRequest $r, string $phaseKey): bool
    {
        $stages = RequestStage::where('service_request_id', $r->id)->where('phase_key', $phaseKey)->where('gap', false)->get()->keyBy('stage_key');
        $verDone = ($stages[Definition::verKey($phaseKey)]->status ?? null) === 'done';
        foreach ($stages as $s) {
            if ($s->status !== 'waiting') {
                continue;
            }
            if ($s->optional && $s->selected === false) {
                $s->update(['status' => 'skipped', 'completed_at' => now()]);
                Activity::log($r, 'stage_skipped', "Langkah \"{$s->name}\" dilewati (opsional, tidak dipilih).", true);

                return true;
            }
            if (! $this->requirementsMet($s, $stages)) {
                continue;
            }
            if ($s->optional && $s->selected === null && ! $verDone) {
                continue; // tahap opsional menunggu klasifikasi Tim Verifikasi
            }
            if ($s->type === 'opd') {
                $this->openOpdStage($r, $s);

                return true;
            }
            $s->update(['status' => 'ready']);
            StageParts::ensure($s, $r); // bagian sub-tim ada sejak tahap siap, agar bisa ditunjuk dan dilihat sub-tim pemegangnya
            StageBecameReady::dispatch($r, $s);

            return true;
        }

        return false;
    }

    /** Tahap minta data OPD (docs/28 R10): langsung masuk waiting_opd dan tampilkan formulirnya ke OPD. */
    private function openOpdStage(ServiceRequest $r, RequestStage $s): void
    {
        $def = Definition::of($r->version)->stageDef($s->phase_key, $s->stage_key) ?? [];
        $form = $def['form'] ?? [];
        $comps = $form['components'] ?? [];
        if (! $comps) {
            $comps = [['key' => 'tanggapan', 'type' => 'note', 'label' => 'Tanggapan atau keterangan OPD', 'required' => true]];
        }
        CardService::setStatus($s, 'waiting_opd', ['started_at' => now()]);
        $ci = $this->cards->instantiate($r, $s, null, [
            'title' => $form['title'] ?? $s->name,
            'description' => $form['description'] ?? null,
            'kind' => 'request',
            'components' => $comps,
            'purpose' => 'opd_stage',
            'service_card_key' => $form['key'] ?? ('f_'.$s->stage_key),
        ]);
        Activity::log($r, 'card_shown', "Menunggu OPD mengisi formulir \"{$ci->title}\" di langkah \"{$s->name}\".");
        CardShown::dispatch($r, $s, $ci);
    }

    /** Semua tahap di "after" sudah selesai atau dilewati. */
    public function requirementsMet(RequestStage $s, $stagesByKey): bool
    {
        return collect($s->after ?? [])->every(fn ($k) => isset($stagesByKey[$k]) && in_array($stagesByKey[$k]->status, ['done', 'skipped'], true));
    }

    /** Kunci semua tahap yang menjadi syarat (langsung/tidak langsung) tahap $s. Tahap tim selalu boleh kembali ke verifikasi. */
    public function ancestors(ServiceRequest $r, RequestStage $s): array
    {
        $all = RequestStage::where('service_request_id', $r->id)->where('phase_key', $s->phase_key)->get()->keyBy('stage_key');
        $out = [];
        $stack = [$s->stage_key];
        while ($stack) {
            foreach ($all[array_pop($stack)]->after ?? [] as $a) {
                if (! in_array($a, $out, true) && isset($all[$a])) {
                    $out[] = $a;
                    $stack[] = $a;
                }
            }
        }
        $ver = Definition::verKey($s->phase_key);
        if ($s->type === 'team' && ! in_array($ver, $out, true)) {
            $out[] = $ver;
        }

        return $out;
    }
}
