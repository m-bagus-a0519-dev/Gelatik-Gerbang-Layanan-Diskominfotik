<?php

namespace App\Workflow\Actions;

use App\Enums\Role;
use App\Events\Workflow\CardResponded;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestItem;
use App\Models\RequestStage;
use App\Models\User;
use App\Workflow\AnswerRepair;
use App\Workflow\CardService;
use App\Workflow\PhaseManager;
use App\Workflow\RequestStatusResolver;
use App\Workflow\StageGuard;
use App\Workflow\StageScheduler;
use Illuminate\Support\Facades\DB;

/**
 * OPD (atau Tim Verifikasi atas nama OPD, docs/20) merespons kartu. Akibatnya bergantung pada tujuan kartu: perbaikan → verifikasi dilanjutkan,
 * opening → item kebutuhan fase itu disimpan lalu fase dibuka, tanya_opd → tahap kembali ditinjau ulang, kartu biasa → tahap lepas dari "menunggu OPD".
 */
class RespondCard
{
    public function __construct(private StageGuard $guard, private CardService $cards, private PhaseManager $phases, private RequestStatusResolver $status, private StageScheduler $scheduler) {}

    public function handle(CardInstance $ci, array $values, array $files, ?User $user, array $items = []): void
    {
        DB::transaction(function () use ($ci, $values, $files, $user, $items) {
            $r = $this->guard->lockRequest($ci->service_request_id);
            $ci->refresh();
            if ($ci->status !== 'open' || $ci->kind !== 'request') {
                $this->guard->fail('card', 'Formulir ini sudah ditutup.');
            }
            if ($ci->purpose === 'opening') {
                $this->phases->ensureOpeningAllowed($r, $ci);
            }
            $this->cards->storeResponses($ci, $values, $files, $user, true);
            if ($ci->purpose === 'opening') {
                foreach ($items as $it) {
                    RequestItem::create(['service_request_id' => $r->id, 'package_item_id' => $it['package_item_id'], 'stage_key' => $it['stage_key'], 'data' => $it['data'] ?? []]);
                }
            }
            Activity::log($r, 'card_responded', $user === null || $user->role === Role::Opd
                ? 'OPD mengisi formulir "'.$ci->title.'"'.($user ? '.' : ' lewat '.($r->apiKey?->name ?? 'bot').'.')
                : "Formulir \"{$ci->title}\" diisi oleh {$user->name} atas nama OPD.");
            $stage = $ci->stage;

            match ($ci->purpose) {
                'perbaikan' => $this->afterRepair($r, $stage, $ci),
                'opening' => $this->phases->openFromOpd($r),
                'tanya_opd' => CardService::setStatus($stage, 'review'),
                'followup' => $this->afterFollowup($r, $stage),
                'opd_stage' => $this->afterOpdStage($r, $stage),
                default => $stage ? $this->cards->syncWaitingOpd($stage) : null,
            };
            CardResponded::dispatch($r, $ci);
        });
    }

    private function afterRepair($r, RequestStage $ver, CardInstance $repair): void
    {
        AnswerRepair::apply($repair);
        CardService::setStatus($ver, 'in_progress');
        RequestStage::where('service_request_id', $r->id)->where('notice', 'berkas_dikembalikan')->update(['notice' => null]);
        $this->status->sync($r);
    }

    /** Sinkronkan semua tahap tim yang sedang menunggu OPD (mendukung tim paralel yang menunggu formulir susulan bersama). */
    private function afterFollowup($r, ?RequestStage $stage): void
    {
        RequestStage::where('service_request_id', $r->id)
            ->where('type', 'team')
            ->whereIn('status', StageGuard::STARTED)
            ->get()
            ->each(fn ($st) => $this->cards->syncWaitingOpd($st));
        if ($stage) {
            $this->cards->syncWaitingOpd($stage);
        }
        $this->status->sync($r);
    }

    /** Cabang OPD selesai begitu OPD mengirim formulirnya; penerusnya langsung dijadwalkan (docs/09 poin 1). */
    private function afterOpdStage($r, ?RequestStage $stage): void
    {
        if (! $stage) {
            return;
        }
        CardService::setStatus($stage, 'done', ['completed_at' => now()]);
        Activity::log($r, 'stage_completed', "Langkah OPD \"{$stage->name}\" selesai.");
        $this->scheduler->advance($r);
    }
}
