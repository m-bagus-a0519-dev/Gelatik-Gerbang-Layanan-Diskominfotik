<?php

namespace App\Support;

use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Opd;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use App\Workflow\Definition;
use App\Workflow\ItemOffer;
use App\Workflow\ServiceCards;
use App\Workflow\TitleQuestion;

/**
 * Menyusun data formulir pengajuan OPD dan katalog layanan dari definisi alur: item yang bisa dipilih
 * per tahap, kartu pengajuan fase pertama (beserta template), dan katalog data Inventaris SPBE.
 */
class ApplyFormPresenter
{
    /**
     * Kartu pengajuan satu fase dalam bentuk formulir: kartu layanan dulu (surat permohonan dan isian bersama), lalu
     * kartu Tim Verifikasi bentuk lama (ver_cards) dan kartu "saat pengajuan" paket yang belum tertutup isian baku.
     * Setiap kartu: {id, title, description, team, components}; id kartu layanan berawalan "s_".
     */
    public static function submissionCards(Definition $def, array $phase): array
    {
        $out = [];
        foreach ($phase['service_cards'] ?? [] as $sc) {
            $out[] = ['id' => ServiceCards::FORM_PREFIX.$sc['key'], 'title' => $sc['title'], 'description' => $sc['description'] ?? null,
                'team' => null, 'service' => true, 'components' => $sc['components'] ?? []];
        }
        $fields = $def->fieldsUpTo($phase['key']);
        $set = $def->packages();
        // Bentuk lama: kartu Tim Verifikasi yang dipilih per fase (ver_cards), dibaca langsung.
        $packageCards = Card::with('package.team')->whereIn('id', $phase['ver_cards'] ?? [])->orderBy('position')->get()
            ->map(fn ($c) => [$c, $c->package->team->name]);
        foreach (array_unique(array_column($phase['stages'] ?? [], 'package')) as $code) {
            $team = $set->package($code)?->team?->name;
            $packageCards = $packageCards->concat($set->cards($code, 'submission')->map(fn ($c) => [$c, $team]));
        }
        foreach ($packageCards as [$c, $team]) {
            if (! ServiceCards::covers($fields, $c->components ?? [])) {
                $out[] = ['id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'team' => $team,
                    'service' => false, 'components' => $c->components ?? []];
            }
        }

        return $out;
    }

    /** Lengkapi komponen untuk formulir OPD: tautan template, nilai awal isian otomatis; buang petunjuk internal. */
    public static function forOpd(array $cards, ?User $u, ?Opd $opd = null): array
    {
        $templates = DocumentTemplate::pluck('name', 'id');
        $prefill = ['opd_name' => ($opd ?? $u?->opd)?->name, 'user_name' => $u?->name, 'user_email' => $u?->email];

        return array_map(fn ($c) => ['components' => array_map(fn ($comp) => array_diff_key($comp, array_flip(['verify_hint', 'recipients'])) + [
            'template' => ! empty($comp['template_id']) && isset($templates[$comp['template_id']]) ? ['name' => $templates[$comp['template_id']], 'url' => "/template/{$comp['template_id']}"] : null,
            'initial' => ! empty($comp['prefill']) ? ($prefill[$comp['prefill']] ?? null) : null,
        ], $c['components'])] + $c, $cards);
    }

    /** $opd hanya diisi saat petugas mengajukan atas nama OPD (docs/20); selain itu OPD milik $u. */
    public static function form(Service $service, ?User $u = null, ?Opd $opd = null): array
    {
        $def = Definition::of($service->activeVersion);
        $first = $def->phases()[0];
        $groups = self::itemGroups($def, $first);

        return [
            'service' => ['id' => $service->id, 'code' => $service->code, 'name' => $service->name, 'description' => $service->description, 'icon' => $service->icon,
                'emergency' => $def->verificationMode() === 'auto', 'require_items' => $groups && $service->require_items, 'title_from' => TitleQuestion::of($def),
                'phases' => collect($def->phases())->map(fn ($p) => ['name' => $p['name'], 'opened_by' => $p['opened_by'] ?? 'auto', 'result_label' => $p['result_label'] ?? null])],
            'itemGroups' => $groups,
            'cards' => self::forOpd(self::submissionCards($def, $first), $u, $opd),
            'catalogs' => CatalogOptions::lists(self::catalogSources($groups), $opd ?? $u?->opd),
            'uploadTypes' => config('workflow.upload_types'),
        ];
    }

    /** Item yang ditawarkan di fase, dikelompokkan per tahap. */
    public static function itemGroups(Definition $def, array $phase): array
    {
        $groups = [];
        foreach (ItemOffer::forPhase($def, $phase) as ['item' => $item, 'stage' => $st]) {
            $pkg = $item->package;
            $groups[$st['key']] ??= [
                'stage_key' => $st['key'], 'stage' => $st['name'] ?? $pkg->name, 'team' => $pkg->team->name, 'package' => $pkg->name,
                'description' => $pkg->description, 'optional' => (bool) ($st['optional'] ?? false), 'items' => [],
            ];
            $groups[$st['key']]['items'][] = ['id' => $item->id, 'name' => $item->name, 'description' => $item->description, 'fields' => $item->fields ?? [],
                'catalog_source' => self::hasCatalogField($item->fields ?? []) ? ($item->catalog_source ?: CatalogOptions::DEFAULT) : null];
        }

        return array_values($groups);
    }

    public static function catalogSources(array $groups): array
    {
        return collect($groups)->flatMap(fn ($g) => array_column($g['items'], 'catalog_source'))->filter()->unique()->values()->all();
    }

    private static function hasCatalogField(array $fields): bool
    {
        return collect($fields)->contains('type', 'catalog');
    }

    /** Katalog layanan untuk OPD (tanpa N+1 query; sertakan estimasi & urutan unggulan). */
    public static function catalog(): array
    {
        $teamNames = Team::pluck('name', 'code');

        return Service::where('is_active', true)
            ->whereNotNull('active_version_id')
            ->with('activeVersion')
            ->orderByDesc('featured')
            ->orderBy('featured_order')
            ->orderBy('name')
            ->get()
            ->map(function (Service $s) use ($teamNames) {
                $def = $s->activeVersion->definition ?? [];
                $phases = collect($def['phases'] ?? [])->map(fn ($p) => [
                    'name' => $p['name'],
                    // Langkah "menunggu OPD" (Kotak OPD di tengah) tidak punya tim.
                    'teams' => collect($p['stages'] ?? [])
                        ->filter(fn ($st) => ! empty($st['team']))
                        ->map(fn ($st) => $teamNames[$st['team']] ?? $st['team'])
                        ->filter()
                        ->unique()
                        ->values()
                        ->all(),
                ])->values()->all();

                return [
                    'id' => $s->id,
                    'code' => $s->code,
                    'name' => $s->name,
                    'icon' => $s->icon,
                    'category' => $s->category,
                    'description' => $s->description,
                    'keywords' => $s->keywords,
                    'estimate_label' => $s->estimate_label,
                    'is_fast' => (bool) $s->is_fast,
                    'featured' => (bool) $s->featured,
                    'phases' => $phases,
                    'emergency' => ($def['verification_mode'] ?? 'manual') === 'auto',
                ];
            })->all();
    }
}
