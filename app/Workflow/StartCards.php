<?php

namespace App\Workflow;

use App\Events\Workflow\CardShown;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\RequestStage;

/**
 * Formulir susulan milik layanan ("tanya saat tim mulai" di kotak OPD): muncul ke OPD saat tim menekan Mulai.
 * Isian yang sudah diminta tim lain di permohonan yang sama tidak diminta lagi.
 */
class StartCards
{
    public function __construct(private CardService $cards) {}

    public function show(RequestStage $s): void
    {
        $r = $s->request;
        $def = Definition::of($r->version);
        $card = collect($def->allTeamStages())->firstWhere('key', $s->stage_key)['start_card'] ?? null;
        if (! $card) {
            return;
        }
        $asked = CardInstance::where('service_request_id', $r->id)->where('service_card_key', $card['key'])->get()
            ->flatMap(fn ($c) => array_column($c->components ?? [], 'key'))->all();
        $components = array_values(array_filter($card['components'], fn ($c) => ! in_array($c['key'], $asked, true)));
        if (! array_filter($components, fn ($c) => ! ComponentRules::isDisplay($c))) {
            return;
        }
        $ci = $this->cards->instantiate($r, $s, null, [
            'title' => $card['title'], 'description' => $card['description'] ?? null, 'kind' => 'request',
            'components' => $components, 'purpose' => 'followup', 'service_card_key' => $card['key'],
        ]);
        Activity::log($r, 'card_shown', "Formulir \"{$ci->title}\" ditampilkan ke OPD saat {$s->team->name} mulai.");
        CardShown::dispatch($r, $s, $ci);
    }
}
