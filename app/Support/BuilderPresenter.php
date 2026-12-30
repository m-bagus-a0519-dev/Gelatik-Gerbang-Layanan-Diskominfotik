<?php

namespace App\Support;

use App\Integration\RequestContent;
use App\Models\ApiKey;
use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Workflow\ComponentRules;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\Flow\RequestMatch;

/**
 * Data halaman penyusun layanan: versi, tim dan paket (beserta kartu, item, keluaran untuk kartu layanan dan uji jalan),
 * pemeriksaan sebelum terbit, paket yang berubah sejak versi terbit, dan pilihan editor kartu.
 */
final class BuilderPresenter
{
    public static function props(Service $service, ServiceVersion $version): array
    {
        $snapshot = $version->status === 'draft' ? [] : ($version->package_snapshot ?? []);
        $teams = Team::with(['packages.cards', 'packages.items', 'parent'])->withCount('workers')->orderBy('parent_id')->orderBy('name')->get();
        $ver = Team::verification();
        $usedTeams = collect($version->definition['phases'] ?? [])->flatMap(fn ($ph) => array_merge($ph['stages'] ?? [], $ph['gap_stages'] ?? []))
            ->merge($version->definition['flow']['nodes'] ?? [])->merge(array_map(fn ($c) => ['team' => $c], $version->definition['flow']['teams'] ?? []))
            ->pluck('team')->filter()->unique()->values()->all();
        $checked = FlowTranslator::run($version->definition);

        // Draf dibuka dalam bentuk terkini (mis. pertanyaan "saat tim mulai" sudah pindah ke formulir); versi terbit apa adanya.
        $definition = $version->status === 'draft' && FlowTranslator::isFlow($version->definition) ? $checked['definition'] : $version->definition;

        return [
            'service' => $service->only(['id', 'code', 'name', 'description', 'keywords', 'category', 'icon', 'estimate_label', 'is_active', 'active_version_id', 'allow_letter', 'bot_mode', 'stall_days', 'require_items'])
                + ['stall_default' => StageStats::defaultStallDays()]
                // Kunci mana saja yang bisa membaca layanan ini bila jalur bot dibuka (docs/20 §1).
                + ['bot_keys' => ApiKey::where('module', 'layanan')->whereNull('revoked_at')->orderBy('name')->get()
                    ->filter(fn (ApiKey $k) => $k->service_ids === null || in_array($service->id, $k->service_ids, true))
                    ->map(fn (ApiKey $k) => ['name' => $k->name, 'level' => $k->level, 'reach' => RequestContent::reach($k)])->values()],
            'version' => ['id' => $version->id, 'number' => $version->number, 'status' => $version->status, 'definition' => $definition, 'layout' => $version->layout, 'published_at' => $version->published_at?->toIso8601String()],
            'versions' => $service->versions()->get(['id', 'number', 'status', 'published_at'])->map(fn ($v) => $v->only(['id', 'number', 'status']) + ['published_at' => $v->published_at?->toIso8601String()]),
            // U-13: tim tanpa paket aktif tidak bisa dipilih untuk tahap, jadi tidak ditawarkan (kecuali sudah dipakai draf ini).
            'teams' => $teams->where('kind', 'layanan')
                ->filter(fn ($t) => $t->packages->where('is_active', true)->isNotEmpty() || in_array($t->code, $usedTeams, true))->map(fn ($t) => [
                'code' => $t->code, 'name' => $t->name, 'full_name' => $t->fullName(), 'color' => $t->color, 'admins' => $t->workers_count, 'parent' => $t->parent?->code,
                // UB-4: versi terbit menampilkan paket dari salinan saat terbit (yang dipakai permohonan), bukan paket terkini.
                'packages' => $t->packages->where('is_active', true)->map(function ($p) use ($snapshot) {
                    $sp = $snapshot[$p->code] ?? null;
                    $cards = $sp ? collect($sp['cards']) : $p->cards->map->only(['id', 'title', 'description', 'kind', 'show_when', 'components']);
                    $items = $sp ? collect($sp['items']) : $p->items->map->only(['id', 'name', 'description', 'fields']);

                    return [
                        'id' => $p->id, 'code' => $p->code, 'name' => $sp['name'] ?? $p->name, 'description' => $sp['description'] ?? $p->description,
                        'items' => $items->count(),
                        'item_list' => $items->map(fn ($i) => ['id' => $i['id'], 'name' => $i['name'], 'description' => $i['description'] ?? null, 'asks' => array_column($i['fields'] ?? [], 'label')])->values(),
                        'outputs' => $sp['outputs'] ?? $p->outputs ?? [], 'inputs' => $sp['inputs'] ?? $p->inputs ?? [],
                        'request_detail' => $sp ? ($sp['request_detail'] ?? null) : $p->request_detail, 'request_mark' => RequestMatch::mark($sp ? ($sp['request_detail'] ?? null) : $p->request_detail), 'asked_by' => RequestMatch::askedBy($sp ? ($sp['request_detail'] ?? null) : $p->request_detail, $cards), 'requirements' => $sp ? ($sp['requirements'] ?? null) : $p->requirements, 'version' => $sp['version'] ?? $p->version,
                        'cards' => $cards->map(fn ($c) => ['id' => $c['id'], 'title' => $c['title'], 'description' => $c['description'] ?? null, 'kind' => $c['kind'],
                            'show_when' => $c['show_when'], 'components' => $c['components'] ?? []])->values(),
                    ];
                })->values(),
            ])->values(),
            'verCards' => Card::whereIn('package_id', Package::where('team_id', $ver->id)->pluck('id'))->where('show_when', 'submission')->get(['id', 'title', 'description', 'components']),
            'verTeam' => [
                'code' => $ver->code, 'name' => $ver->name, 'full_name' => $ver->fullName(), 'color' => $ver->color, 'admins' => $ver->workers()->count(), 'parent' => null,
                'packages' => Package::with(['cards', 'items'])->where('team_id', $ver->id)->where('is_active', true)->get()->map(fn ($p) => [
                    'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'description' => $p->description,
                    'items' => $p->items->count(), 'item_list' => $p->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'description' => $i->description, 'asks' => array_column($i->fields ?? [], 'label')])->values(),
                    'outputs' => $p->outputs ?? [], 'inputs' => $p->inputs ?? [], 'version' => $p->version, 'request_detail' => $p->request_detail, 'request_mark' => RequestMatch::mark($p->request_detail), 'asked_by' => RequestMatch::askedBy($p->request_detail, $p->cards), 'requirements' => $p->requirements,
                    'cards' => $p->cards->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'kind' => $c->kind, 'show_when' => $c->show_when, 'components' => $c->components ?? []])->values(),
                ])->values(),
            ],
            // Saran kategori di langkah 1 (docs/28 A9), agar salah ketik tidak membuat kategori baru.
            'categories' => Service::whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'issues' => $checked['issues'],
            'analysis' => $checked['analysis'],
            'canTest' => $checked['can_test'] ?? false,
            'standardFields' => config('workflow.standard_fields'),
            'packageChanges' => self::packageChanges($version),
            'inventoryStatuses' => config('workflow.inventory_statuses'),
            'cardOptions' => ComponentRules::options(),
            // Template semua tim untuk isian unggah kartu layanan (mis. template surat permohonan milik Tim Verifikasi).
            'templates' => DocumentTemplate::with('team')->where('is_active', true)->orderBy('name')->get()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'version' => $t->version, 'file' => $t->original_name, 'url' => "/template/{$t->id}", 'own' => false, 'team' => $t->team?->name,
            ]),
        ];
    }

    /** Paket yang sudah berubah sejak versi terbit ini mengambil salinannya: perlu draf dan terbit ulang agar berlaku. */
    public static function packageChanges(ServiceVersion $version): array
    {
        $snap = $version->package_snapshot ?? [];

        return Package::whereIn('code', array_keys($snap))->get()->filter(fn ($p) => $p->version > ($snap[$p->code]['version'] ?? 0))
            ->map(fn ($p) => ['code' => $p->code, 'name' => $p->name, 'used' => $snap[$p->code]['version'] ?? null, 'current' => $p->version])->values()->all();
    }
}
