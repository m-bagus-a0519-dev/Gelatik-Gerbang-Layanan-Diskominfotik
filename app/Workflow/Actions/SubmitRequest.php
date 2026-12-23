<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\RequestItem;
use App\Models\ServiceRequest;
use App\Workflow\CardService;
use App\Workflow\Definition;
use App\Workflow\PhaseManager;
use App\Workflow\TicketNumber;
use Illuminate\Support\Facades\DB;

/** OPD (atau petugas atas nama OPD) mengirim permohonan: nomor tiket, item pilihan, isian kartu pengajuan, lalu fase pertama dibuka. */
class SubmitRequest
{
    public function __construct(private TicketNumber $tickets, private PhaseManager $phases, private CardService $cards) {}

    /**
     * @param  array  $items  [{package_item_id, stage_key, data:{}}]
     * @param  array  $cardResponses  [card_id => [component_key => nilai]]
     * @param  array  $files  [card_id => [component_key => UploadedFile]]
     */
    public function handle(ServiceRequest $r, array $items, array $cardResponses, array $files): ServiceRequest
    {
        return DB::transaction(function () use ($r, $items, $cardResponses, $files) {
            $def = Definition::of($r->version);
            $r->update(['ticket_no' => $this->tickets->next(), 'status' => 'verifikasi', 'submitted_at' => now()]);
            foreach ($items as $it) {
                RequestItem::create(['service_request_id' => $r->id, 'package_item_id' => $it['package_item_id'], 'stage_key' => $it['stage_key'], 'data' => $it['data'] ?? []]);
            }
            $this->phases->createPhaseRows($r, $def);
            Activity::log($r, 'submitted', match ($r->channel) {
                'letter' => "Permohonan dari surat resmi nomor {$r->letter_number} diinput oleh ".auth()->user()?->name.'.',
                'bot' => "Permohonan diajukan {$r->applicantName()} (menurut pemohon) lewat ".($r->apiKey?->name ?? 'bot').'.',
                default => 'Permohonan diajukan oleh '.auth()->user()?->name.'.',
            });

            $first = $def->phases()[0];
            $this->phases->createStages($r, $first);
            $this->cards->createSubmissionCards($r, $first, $cardResponses, $files);
            $this->phases->open($r, $first['key']);

            return $r->fresh();
        });
    }
}
