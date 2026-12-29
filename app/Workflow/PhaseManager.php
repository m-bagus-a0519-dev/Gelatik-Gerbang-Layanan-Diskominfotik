<?php

namespace App\Workflow;

use App\Events\Workflow\PhaseAwaitingOpd;
use App\Events\Workflow\RequestCompleted;
use App\Events\Workflow\StageBecameReady;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\Package;
use App\Models\RequestItem;
use App\Models\RequestPhase;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\Team;

/**
 * Siklus fase: membuat baris fase dan tahap dari definisi, membuka fase (termasuk verifikasi otomatis
 * untuk layanan darurat), menyiapkan fase berikutnya (dibuka OPD atau otomatis), tahap masa jeda,
 * dan menutup permohonan saat fase terakhir selesai.
 */
class PhaseManager
{
    /** Catatan otomatis saat pemeriksaan dilewati; bukan pesan untuk tim. */
    public const NOTHING_TO_CHECK = 'Tidak ada isian yang perlu diperiksa Tim Verifikasi.';

    public function __construct(private StageScheduler $scheduler, private CardService $cards, private RequestStatusResolver $status) {}

    /** Buat baris semua fase (status pending) saat permohonan dikirim. */
    public function createPhaseRows(ServiceRequest $r, Definition $def): void
    {
        foreach ($def->phases() as $i => $p) {
            RequestPhase::create([
                'service_request_id' => $r->id, 'phase_key' => $p['key'], 'name' => $p['name'],
                'position' => $i + 1, 'opened_by' => $p['opened_by'] ?? 'auto',
            ]);
        }
    }

    /** Buat tahap satu fase: Verifikasi + tahap tim + Konsolidasi (semua "menunggu"). Aman dipanggil dua kali. */
    public function createStages(ServiceRequest $r, array $phase): void
    {
        $pk = $phase['key'];
        if (RequestStage::where('service_request_id', $r->id)->where('phase_key', $pk)->exists()) {
            return;
        }
        $ver = Team::verification();
        $verPkg = Package::where('team_id', $ver->id)->orderBy('id')->value('id');
        $names = config('workflow.stage_names');
        $mk = fn (array $a) => RequestStage::create($a + ['service_request_id' => $r->id, 'phase_key' => $pk, 'status' => 'waiting']);

        $mk(['stage_key' => Definition::verKey($pk), 'type' => 'verification', 'name' => $names['verification'], 'team_id' => $ver->id, 'package_id' => $verPkg, 'after' => []]);
        $keys = [Definition::verKey($pk)];
        foreach ($phase['stages'] ?? [] as $s) {
            if (($s['type'] ?? 'team') === 'opd') {
                $mk(['stage_key' => $s['key'], 'type' => 'opd', 'name' => $s['name'] ?? 'Menunggu OPD', 'team_id' => $ver->id,
                    'package_id' => null, 'optional' => false, 'after' => Definition::resolveAfter($pk, $s['after'] ?? null)]);
                $keys[] = $s['key'];

                continue;
            }
            $team = Team::where('code', $s['team'])->firstOrFail();
            $mk(['stage_key' => $s['key'], 'type' => 'team', 'name' => $s['name'] ?? $team->name, 'team_id' => $team->id,
                'package_id' => Package::where('code', $s['package'] ?? '')->value('id'),
                'optional' => (bool) ($s['optional'] ?? false), 'after' => Definition::resolveAfter($pk, $s['after'] ?? null)]);
            $keys[] = $s['key'];
        }
        $mk(['stage_key' => Definition::konsKey($pk), 'type' => 'consolidation', 'name' => $names['consolidation'], 'team_id' => $ver->id, 'package_id' => $verPkg, 'after' => $keys]);
    }

    /** Buka fase: catat, loloskan verifikasi bila mode darurat, lalu majukan tahap. */
    public function open(ServiceRequest $r, string $phaseKey): void
    {
        $phase = RequestPhase::where('service_request_id', $r->id)->where('phase_key', $phaseKey)->firstOrFail();
        $phase->update(['status' => 'open', 'opened_at' => now()]);
        $r->update(['current_phase' => $phaseKey]);
        Activity::log($r, 'phase_opened', "Bagian \"{$phase->name}\" dibuka.");

        $def = $this->definition($r);
        if (! $def->needsVerification($def->phase($phaseKey) ?? [])) {
            // Darurat, atau tidak ada isian yang perlu diperiksa: tahap opsional dijalankan kecuali yang mengikuti isian OPD bernilai "tidak".
            $emergency = $def->verificationMode() === 'auto';
            RequestStage::where('service_request_id', $r->id)->where('phase_key', $phaseKey)->where('optional', true)->get()
                ->each(fn ($s) => $s->update(['selected' => OptionalSuggest::forKey($r, $s->stage_key) ?? true]));
            $note = $emergency ? 'Diloloskan otomatis (layanan darurat).' : self::NOTHING_TO_CHECK;
            RequestStage::where('service_request_id', $r->id)->where('stage_key', Definition::verKey($phaseKey))
                ->update(['status' => 'done', 'started_at' => now(), 'completed_at' => now(), 'handover_note' => $note]);
            Activity::log($r, 'auto_verified', $emergency ? 'Berkas diloloskan otomatis sesuai mode layanan darurat.' : "Verifikasi dilewati: {$note}");
        }
        $this->scheduler->advance($r);
    }

    /** Tutup fase yang konsolidasinya selesai, lalu buka/siapkan fase berikutnya atau selesaikan permohonan. */
    public function closeAndContinue(ServiceRequest $r, string $phaseKey): void
    {
        RequestPhase::where('service_request_id', $r->id)->where('phase_key', $phaseKey)->update(['status' => 'done', 'completed_at' => now()]);
        $def = $this->definition($r);
        $this->createGapStages($r, $def->phase($phaseKey));

        $next = $def->nextPhase($phaseKey);
        if (! $next) {
            RequestStage::where('service_request_id', $r->id)->where('status', 'waiting')->update(['status' => 'stopped']);
            $r->update(['status' => 'selesai', 'completed_at' => now()]);
            Activity::log($r, 'completed', 'Permohonan selesai.');
            RequestCompleted::dispatch($r);

            return;
        }
        $this->createStages($r, $next);
        $r->update(['current_phase' => $next['key']]);
        if (($next['opened_by'] ?? 'auto') === 'opd') {
            $this->awaitOpd($r, $next);
        } else {
            $this->open($r, $next['key']);
        }
    }

    /** Fase berikutnya dibuka OPD: siapkan kartu pengajuan fase itu + kartu pembuka. */
    private function awaitOpd(ServiceRequest $r, array $next): void
    {
        RequestPhase::where('service_request_id', $r->id)->where('phase_key', $next['key'])->update(['status' => 'waiting_opd']);
        $this->cards->createSubmissionCards($r, $next);
        $opening = $next['opening_card'] ?? [];
        $ver = RequestStage::where('service_request_id', $r->id)->where('stage_key', Definition::verKey($next['key']))->first();
        $this->cards->system($r, $ver, 'opening', ['phase' => $next['name']], array_filter([
            'title' => $opening['title'] ?? null, 'description' => $opening['description'] ?? null, 'components' => $opening['components'] ?? null,
        ]));
        Activity::log($r, 'waiting_opd', "Menunggu OPD melanjutkan ke \"{$next['name']}\".");
        $this->status->sync($r);
        PhaseAwaitingOpd::dispatch($r, $next);
    }

    /** Kartu pembuka hanya boleh dikirim setelah kartu lain di fase itu diisi. */
    public function ensureOpeningAllowed(ServiceRequest $r, CardInstance $opening): void
    {
        $pending = CardInstance::where('service_request_id', $r->id)->where('id', '!=', $opening->id)->where('kind', 'request')
            ->where('status', 'open')->whereHas('stage', fn ($q) => $q->where('phase_key', $r->current_phase))->exists();
        if ($pending) {
            app(StageGuard::class)->fail('card', 'Lengkapi dulu formulir lain di bagian ini sebelum melanjutkan.');
        }
    }

    /** OPD mengirim kartu pembuka: buka fase yang sedang menunggu. */
    public function openFromOpd(ServiceRequest $r): void
    {
        RequestPhase::where('service_request_id', $r->id)->where('phase_key', $r->current_phase)->update(['status' => 'pending']);
        $this->open($r, $r->current_phase);
    }

    /** Tahap masa jeda berjalan setelah fase selesai; tahap opsional jalan bila ada item yang disetujui. */
    private function createGapStages(ServiceRequest $r, ?array $phaseDef): void
    {
        foreach ($phaseDef['gap_stages'] ?? [] as $s) {
            $team = Team::where('code', $s['team'])->firstOrFail();
            $optional = (bool) ($s['optional'] ?? false);
            $selected = $optional ? RequestItem::where('service_request_id', $r->id)->where('decision', 'approved')->exists() : null;
            $stage = RequestStage::create([
                'service_request_id' => $r->id, 'phase_key' => $phaseDef['key'], 'stage_key' => $s['key'], 'type' => 'team', 'gap' => true,
                'name' => $s['name'] ?? $team->name, 'team_id' => $team->id, 'package_id' => Package::where('code', $s['package'] ?? '')->value('id'),
                'optional' => $optional, 'selected' => $selected, 'after' => [],
                'status' => $optional && ! $selected ? 'skipped' : 'ready',
            ]);
            if ($stage->status === 'ready') {
                StageBecameReady::dispatch($r, $stage);
            }
        }
    }

    public function definition(ServiceRequest $r): Definition
    {
        return Definition::of($r->version);
    }
}
