<?php

namespace App\Workflow\Actions;

use App\Events\Workflow\PhaseCompleted;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\Result;
use App\Workflow\Definition;
use App\Workflow\PhaseManager;

/**
 * Penutupan oleh tim (Fitur baris 46): fase dengan "closing": "team" selesai begitu semua tahap timnya selesai,
 * tanpa konsolidasi Tim Verifikasi. Kartu informasi "saat selesai" dari tim menjadi isi hasil, keluaran resmi
 * tim terlampir. Dipanggil dari listener saat konsolidasi fase itu menjadi siap (di dalam transaksi tindakan).
 */
class CloseByTeam
{
    public function __construct(private PhaseManager $phases) {}

    public static function applies(RequestStage $kons): bool
    {
        return $kons->type === 'consolidation'
            && (Definition::of($kons->request->version)->phase($kons->phase_key)['closing'] ?? 'verification') === 'team';
    }

    public function handle(RequestStage $kons): void
    {
        $r = $kons->request;
        $phase = Definition::of($r->version)->phase($kons->phase_key);
        $infos = CardInstance::where('service_request_id', $r->id)->where('kind', 'info')->whereNotNull('message')
            ->whereHas('stage', fn ($q) => $q->where('phase_key', $kons->phase_key)->where('type', 'team'))->orderBy('id')->pluck('message');
        $result = Result::create([
            'service_request_id' => $r->id, 'phase_key' => $kons->phase_key, 'title' => $phase['result_label'] ?? $phase['name'],
            'note' => $infos->implode("\n\n") ?: 'Diselesaikan oleh tim.', 'sent_by' => auth()->id() ?? 0,
        ]);
        Consolidate::attachOfficialOutputs($r->id, $kons->phase_key, $result);
        $kons->update(['status' => 'done', 'started_at' => now(), 'completed_at' => now(), 'handover_note' => 'Ditutup oleh tim (tanpa pemeriksaan akhir Tim Verifikasi).']);
        $phaseName = RequestPhase::where('service_request_id', $r->id)->where('phase_key', $kons->phase_key)->value('name');
        Activity::log($r, 'result_sent', "Bagian \"{$phaseName}\" ditutup oleh tim. Hasil: \"{$result->title}\".");
        PhaseCompleted::dispatch($r, $kons->phase_key, $result);
        $this->phases->closeAndContinue($r->fresh(), $kons->phase_key);
    }
}
