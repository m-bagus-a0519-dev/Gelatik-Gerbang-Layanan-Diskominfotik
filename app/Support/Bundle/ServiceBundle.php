<?php

namespace App\Support\Bundle;

use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\Service;
use App\Models\Team;
use App\Workflow\Definition;
use App\Workflow\Flow\FlowTranslator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Berkas pindahan layanan (docs/27): satu ZIP berisi layanan beserta semua yang dibutuhkannya, yaitu tim, tugas tim
 * (kebutuhan, formulir, hasil kerja), dan template dokumen. Dipakai memindahkan susunan dari portal uji ke portal asli.
 * Akun, keanggotaan tim, dan permohonan tidak pernah ikut. ID di dalamnya hanya rujukan antar-isi berkas ini;
 * ServiceBundleImport menggantinya dengan ID di portal tujuan.
 */
final class ServiceBundle
{
    public const FORMAT = 'gelatik/layanan';

    public const VERSION = 1;

    public const SERVICE_FIELDS = ['code', 'name', 'description', 'keywords', 'category', 'icon', 'estimate_label', 'is_fast', 'featured', 'featured_order',
        'allow_letter', 'bot_mode', 'stall_days', 'require_items'];

    public const TEAM_FIELDS = ['code', 'name', 'kind', 'description', 'color', 'bidang'];

    public const PACKAGE_FIELDS = ['code', 'name', 'description', 'is_active', 'outputs', 'inputs', 'needs', 'parts', 'request_detail', 'requirements'];

    public const ITEM_FIELDS = ['id', 'name', 'description', 'catalog_source', 'fields', 'position'];

    public const CARD_FIELDS = ['title', 'description', 'kind', 'show_when', 'components', 'position'];

    /**
     * @param  list<int>|null  $serviceIds  null = semua layanan, termasuk tim dan tugas tim yang belum dipakai layanan mana pun
     * @return string path ZIP sementara; pemanggil menghapusnya setelah dikirim
     */
    public static function build(?array $serviceIds = null): string
    {
        [$data, $templates] = self::collect($serviceIds);
        File::ensureDirectoryExists(storage_path('app/tmp'));
        $path = storage_path('app/tmp/layanan-'.Str::random(16).'.zip');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas ZIP tidak bisa dibuat.');
        }
        foreach ($templates as $t) {
            if ($t->path && Storage::exists($t->path)) {
                $zip->addFromString(self::templateFile($t), Storage::get($t->path));
            }
        }
        $zip->addFromString('layanan.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $zip->close();

        return $path;
    }

    /** @return array{0: array, 1: Collection<int, DocumentTemplate>} */
    private static function collect(?array $serviceIds): array
    {
        $services = Service::with(['versions', 'activeVersion'])->when($serviceIds !== null, fn ($q) => $q->whereIn('id', $serviceIds))->orderBy('name')->get()
            ->map(function (Service $s) {
                // Versi terbit yang dibawa; layanan yang belum pernah terbit membawa drafnya.
                $v = $s->activeVersion ?? $s->versions->first();

                return $v ? $s->only(self::SERVICE_FIELDS) + ['published' => $s->active_version_id !== null, 'definition' => $v->definition, 'layout' => $v->layout] : null;
            })->filter()->values();

        $packages = Package::with(['team', 'items', 'cards'])->when($serviceIds !== null, fn ($q) => $q->whereIn('code', self::packageCodes($services->pluck('definition')->all())))->orderBy('id')->get();
        $templateIds = [];
        BundleRefs::map(['services' => $services->all(), 'cards' => $packages->pluck('cards')->flatten()->pluck('components')->all()],
            ['template_id' => function ($id) use (&$templateIds) { return $templateIds[] = $id; }]);
        $templates = DocumentTemplate::with('team')->where(fn ($q) => $q->whereIn('id', array_unique($templateIds))->when($serviceIds === null, fn ($w) => $w->orWhere('is_active', true)))->orderBy('id')->get();

        $teams = Team::with('parent')->get();
        if ($serviceIds !== null) {
            $used = [...$packages->pluck('team_id'), ...$packages->pluck('parts')->flatten(1)->pluck('team_id'), ...$templates->pluck('team_id'),
                ...$teams->whereIn('code', $services->flatMap(fn ($s) => self::teamCodes($s['definition'])))->pluck('id')];
            $used = [...$used, ...$teams->whereIn('id', $used)->pluck('parent_id')];
            $teams = $teams->filter(fn ($t) => $t->isVerification() || in_array($t->id, $used));
        }

        return [[
            'format' => self::FORMAT, 'format_version' => self::VERSION, 'exported_at' => now()->toIso8601String(), 'portal' => config('app.url'),
            // Tim induk lebih dulu, supaya sub-tim bisa langsung menempel.
            'teams' => $teams->sortBy(fn ($t) => [$t->parent_id !== null, $t->id])->map(fn ($t) => ['id' => $t->id, 'parent' => $t->parent?->code] + $t->only(self::TEAM_FIELDS))->values()->all(),
            'templates' => $templates->map(fn ($t) => ['id' => $t->id, 'team' => $t->team->code, 'name' => $t->name, 'original_name' => $t->original_name, 'file' => self::templateFile($t)])->values()->all(),
            'packages' => $packages->map(fn ($p) => ['team' => $p->team->code] + $p->only(self::PACKAGE_FIELDS) + [
                'items' => $p->items->map(fn ($i) => $i->only(self::ITEM_FIELDS))->all(), 'cards' => $p->cards->map(fn ($c) => $c->only(self::CARD_FIELDS))->all(),
            ])->all(),
            'services' => $services->all(),
        ], $templates];
    }

    /** Tugas tim yang dipakai alur, ditambah tugas yang hasil kerjanya dibutuhkan tugas itu. */
    private static function packageCodes(array $definitions): array
    {
        $codes = [];
        foreach ($definitions as $d) {
            $codes = [...$codes, ...array_column((new Definition($d))->allTeamStages(), 'package'), ...array_column($d['flow']['nodes'] ?? [], 'package')];
        }
        $queue = $codes = array_values(array_unique(array_filter($codes)));
        while ($queue) {
            $inputs = Package::whereIn('code', $queue)->pluck('inputs')->flatten()->filter()->map(fn ($ref) => explode(':', $ref, 2)[0])->unique();
            $queue = $inputs->diff($codes)->values()->all();
            $codes = [...$codes, ...$queue];
        }

        return $codes;
    }

    private static function teamCodes(array $d): array
    {
        return array_filter([...array_column((new Definition($d))->allTeamStages(), 'team'), ...array_column($d['flow']['nodes'] ?? [], 'team'),
            ...(FlowTranslator::isFlow($d) ? $d['flow']['teams'] ?? [] : [])]);
    }

    private static function templateFile(DocumentTemplate $t): string
    {
        return "template/{$t->id}.".strtolower(pathinfo((string) ($t->original_name ?: $t->path), PATHINFO_EXTENSION));
    }
}
