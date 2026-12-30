<?php

namespace App\Support\Bundle;

use App\Models\Activity;
use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Support\DefinitionRules;
use App\Workflow\ComponentRules;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\TeamTaskRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Memasukkan berkas dari ServiceBundle. Yang sudah ada dikenali dari kodenya. Layanan selalu masuk sebagai draf, jadi
 * tidak ada layanan terbit yang berubah sebelum admin website memeriksa dan menerbitkannya. Semua masuk atau batal semua.
 */
final class ServiceBundleImport
{
    private const TEMPLATE_TYPES = ['doc', 'docx', 'xls', 'xlsx', 'pdf', 'odt', 'ods'];

    /** Batas isi JSON setelah dibuka, supaya ZIP kecil tidak bisa mengembang memenuhi memori. */
    private const MAX_JSON = 10 * 1024 * 1024;

    private array $teams = [];

    private array $templates = [];

    private array $items = [];

    private array $newFiles = [];

    private function __construct(private ZipArchive $zip, private array $data) {}

    public static function open(string $path): self
    {
        $zip = new ZipArchive;
        $bad = ValidationException::withMessages(['file' => 'Berkas ini bukan hasil ekspor layanan Gelatik.']);
        if ($zip->open($path) !== true) {
            throw $bad;
        }
        $stat = $zip->statName('layanan.json');
        $d = $stat && $stat['size'] <= self::MAX_JSON ? json_decode((string) $zip->getFromName('layanan.json'), true) : null;
        if (! is_array($d) || ($d['format'] ?? null) !== ServiceBundle::FORMAT) {
            throw $bad;
        }
        if (($d['format_version'] ?? 0) > ServiceBundle::VERSION) {
            throw ValidationException::withMessages(['file' => 'Berkas ini dibuat portal versi lebih baru. Perbarui portal ini dulu.']);
        }
        $v = Validator::make($d, [
            'teams' => 'present|array|max:300', 'teams.*.id' => 'required|integer', 'teams.*.code' => 'required|string|max:30', 'teams.*.name' => 'required|string|max:200',
            'teams.*.kind' => 'required|in:layanan,verifikasi', 'teams.*.parent' => 'nullable|string',
            'templates' => 'present|array|max:500', 'templates.*.id' => 'required|integer', 'templates.*.team' => 'required|string', 'templates.*.name' => 'required|string|max:200',
            'templates.*.original_name' => 'nullable|string|max:255', 'templates.*.file' => ['required', 'regex:#^template/\d+\.('.implode('|', self::TEMPLATE_TYPES).')$#'],
            'packages' => 'present|array|max:500', 'packages.*.code' => 'required|string|max:60', 'packages.*.name' => 'required|string|max:200', 'packages.*.team' => 'required|string',
            'packages.*.items' => 'present|array', 'packages.*.items.*.id' => 'required|integer', 'packages.*.items.*.name' => 'required|string|max:200', 'packages.*.cards' => 'present|array',
            'packages.*.cards.*.title' => 'required|string|max:200', 'packages.*.cards.*.kind' => 'required|in:request,info',
            'packages.*.cards.*.show_when' => 'required|in:submission,stage_start,manual,complete', 'packages.*.cards.*.components' => 'present|array',
            'services' => 'present|array|max:300', 'services.*.code' => 'required|string|max:40', 'services.*.name' => 'required|string|max:200',
            'services.*.bot_mode' => 'nullable|in:'.implode(',', Service::BOT_MODES), 'services.*.definition' => 'required|array',
        ]);
        if ($v->fails()) {
            throw ValidationException::withMessages(['file' => 'Isi berkas tidak lengkap atau rusak: '.$v->errors()->first()]);
        }

        return new self($zip, $d);
    }

    /** Ringkasan untuk layar pratinjau: apa saja isinya dan mana yang sudah ada di portal ini. */
    public function preview(): array
    {
        $services = Service::withTrashed()->with('versions')->whereIn('code', array_column($this->data['services'], 'code'))->get()->keyBy('code');
        $row = fn (string $model, array $rows) => (function () use ($model, $rows) {
            $have = $model::whereIn('code', array_column($rows, 'code'))->pluck('code')->all();

            return array_map(fn ($r) => ['code' => $r['code'], 'name' => $r['name'], 'exists' => in_array($r['code'], $have, true)], $rows);
        })();

        return [
            'exported_at' => $this->data['exported_at'] ?? null, 'portal' => $this->data['portal'] ?? null,
            'services' => array_map(fn ($s) => ['code' => $s['code'], 'name' => $s['name'], 'exists' => $services->has($s['code']), 'deleted' => (bool) $services->get($s['code'])?->trashed(),
                'has_draft' => (bool) $services->get($s['code'])?->versions->contains('status', 'draft')], $this->data['services']),
            'teams' => $row(Team::class, $this->data['teams']),
            'packages' => $row(Package::class, $this->data['packages']),
            'templates' => count($this->data['templates']),
        ];
    }

    /**
     * @param  list<string>|null  $serviceCodes  layanan yang diambil; null = semua yang belum ada di portal ini
     * @param  bool  $updateTasks  tugas tim yang sudah ada ditimpa isi berkas; bila tidak, dibiarkan
     * @return array{services: list<array{name: string, issues: list<string>}>, teams: int, packages: int, updated: int}
     */
    public function run(?array $serviceCodes = null, bool $updateTasks = false): array
    {
        $serviceCodes ??= array_diff(array_column($this->data['services'], 'code'), Service::withTrashed()->pluck('code')->all());
        try {
            return DB::transaction(function () use ($serviceCodes, $updateTasks) {
                $out = ['services' => [], 'teams' => $this->teams(), ...$this->packages($updateTasks)];
                foreach ($this->data['services'] as $s) {
                    if (in_array($s['code'], $serviceCodes, true)) {
                        $out['services'][] = $this->service($s);
                    }
                }
                Activity::log(null, 'services_imported', 'Impor susunan layanan: '.(implode(', ', array_column($out['services'], 'name')) ?: 'tanpa layanan')
                    .". Tim baru {$out['teams']}, tugas tim baru {$out['packages']}, diperbarui {$out['updated']}.", true);

                return $out;
            });
        } catch (Throwable $e) {
            Storage::delete($this->newFiles);
            throw_if($e instanceof ValidationException, $e);
            report($e);
            throw ValidationException::withMessages(['file' => 'Isi berkas tidak bisa dipakai, jadi tidak ada yang diubah. Coba ekspor ulang dari portal asalnya.']);
        }
    }

    private function teams(): int
    {
        $new = 0;
        $byCode = [];
        foreach ($this->data['teams'] as $t) {
            // Tim Verifikasi hanya satu di tiap portal, walau kodenya berbeda.
            $team = $t['kind'] === 'verifikasi' ? Team::where('kind', 'verifikasi')->first() : null;
            $team ??= Team::where('code', $t['code'])->first();
            if (! $team) {
                $team = Team::create(array_intersect_key($t, array_flip(ServiceBundle::TEAM_FIELDS)) + ['parent_id' => $byCode[$t['parent'] ?? ''] ?? null]);
                $new++;
            }
            $this->teams[(int) $t['id']] = $byCode[$t['code']] = $team->id;
        }
        $this->teams += $byCode;

        return $new;
    }

    /** @return array{packages: int, updated: int} */
    private function packages(bool $update): array
    {
        $have = Package::with('items')->whereIn('code', array_column($this->data['packages'], 'code'))->get()->keyBy('code');
        $new = $updated = 0;
        foreach ($this->data['packages'] as $p) {
            $pkg = $have->get($p['code']);
            $row = array_intersect_key($p, array_flip(ServiceBundle::PACKAGE_FIELDS));
            // Berkas lama belum punya tulisan tugas: diisi dari daftar kebutuhannya.
            $row += array_key_exists('request_detail', $p) ? [] : TeamTaskRules::textsFrom($p['needs'] ?? []);
            $write = ! $pkg || $update;
            if (! $pkg) {
                $pkg = Package::create($row + ['team_id' => $this->team($p['team'])]);
                $new++;
            } elseif ($update) {
                $pkg->update(['version' => $pkg->version + 1] + $row);
                $updated++;
            }
            $existing = $pkg->items()->get()->keyBy('name');
            foreach ($p['items'] as $i) {
                $item = $existing->get($i['name']);
                $itemRow = array_intersect_key($i, array_flip(ServiceBundle::ITEM_FIELDS));
                unset($itemRow['id']);
                if ($write) {
                    $item ? $item->update($itemRow) : $item = PackageItem::create($itemRow + ['package_id' => $pkg->id]);
                }
                $this->items[(int) $i['id']] = $item?->id;
            }
            if (! $write) {
                continue;
            }
            $pkg->update($this->refs(['needs' => $pkg->needs, 'parts' => $pkg->parts]));
            $keep = [];
            foreach ($p['cards'] as $c) {
                $cardRow = array_intersect_key($c, array_flip(ServiceBundle::CARD_FIELDS));
                $cardRow['components'] = $this->refs($c['components'], $update);
                $this->assertComponents($cardRow['components'], "formulir \"{$c['title']}\"");
                $card = $pkg->cards()->where('title', $c['title'])->whereNotIn('id', $keep)->first();
                $card ? $card->update($cardRow) : $card = Card::create($cardRow + ['package_id' => $pkg->id]);
                $keep[] = $card->id;
            }
            Card::where('package_id', $pkg->id)->whereNotIn('id', $keep)->delete();
        }

        return ['packages' => $new, 'updated' => $updated];
    }

    /** @return array{name: string, issues: list<string>} */
    private function service(array $s): array
    {
        $def = $this->refs($s['definition']);
        if ($problem = DefinitionRules::validator(['definition' => $def])->errors()->first()) {
            throw ValidationException::withMessages(['file' => "Alur layanan \"{$s['name']}\" tidak sah: {$problem}"]);
        }
        $checked = FlowTranslator::run($def);
        $svc = Service::withTrashed()->where('code', $s['code'])->first();
        if ($svc?->trashed()) {
            throw ValidationException::withMessages(['file' => "Layanan \"{$svc->name}\" ada di Layanan terhapus. Pulihkan dulu, lalu impor lagi."]);
        }
        $svc = $svc
            ?? Service::create(array_filter(array_intersect_key($s, array_flip(ServiceBundle::SERVICE_FIELDS)), fn ($v) => $v !== null) + ['is_active' => false]);
        $row = ['definition' => $checked['definition'], 'layout' => is_array($s['layout'] ?? null) ? $s['layout'] : null];
        $draft = ServiceVersion::where('service_id', $svc->id)->where('status', 'draft')->first();
        $draft ? $draft->update($row) : ServiceVersion::create($row + ['service_id' => $svc->id, 'status' => 'draft', 'created_by' => auth()->id(),
            'number' => (int) ServiceVersion::where('service_id', $svc->id)->max('number') + 1]);

        return ['name' => $svc->name, 'issues' => array_values(array_unique(array_column(DefinitionValidator::errors($checked['issues']), 'message')))];
    }

    private function refs(array $data, bool $updateTemplates = false): array
    {
        return BundleRefs::map($data, [
            'template_id' => fn (int $id) => $this->template($id, $updateTemplates),
            'legacy_item_id' => fn (int $id) => $this->items[$id] ?? null,
            'items' => fn (int $id) => $this->items[$id] ?? null,
            'team_id' => fn (int $id) => $this->teams[$id] ?? throw ValidationException::withMessages(['file' => 'Berkas merujuk tim yang tidak ikut di dalamnya.']),
        ]);
    }

    /** Template dengan nama dan tim yang sama dipakai ulang; isi yang berbeda hanya menjadi versi baru bila tugas tim memang diperbarui. */
    private function template(int $id, bool $update): ?int
    {
        if (array_key_exists($id, $this->templates)) {
            return $this->templates[$id];
        }
        $t = collect($this->data['templates'])->firstWhere('id', $id);
        if (! $t) {
            return $this->templates[$id] = null;
        }
        $teamId = $this->team($t['team']);
        $old = DocumentTemplate::where('team_id', $teamId)->where('name', $t['name'])->where('is_active', true)->first();
        $stat = $this->zip->statName($t['file']);
        if (($old && ! $update) || ! $stat) {
            return $this->templates[$id] = $old?->id;
        }
        if ($stat['size'] > config('portal.max_upload_kb') * 1024) {
            throw ValidationException::withMessages(['file' => "Template \"{$t['name']}\" melebihi batas ukuran unggahan."]);
        }
        $content = $this->zip->getFromName($t['file']);
        if ($old && $old->path && Storage::exists($old->path) && Storage::get($old->path) === $content) {
            return $this->templates[$id] = $old->id;
        }
        $path = 'template/'.Str::random(40).'.'.pathinfo($t['file'], PATHINFO_EXTENSION);
        Storage::put($path, $content);
        $this->newFiles[] = $path;
        $new = DocumentTemplate::create(['team_id' => $teamId, 'name' => $t['name'], 'version' => ($old?->version ?? 0) + 1, 'path' => $path, 'original_name' => $t['original_name'] ?? basename($path)]);
        $old?->update(['is_active' => false]);

        return $this->templates[$id] = $new->id;
    }

    private function team(string $code): int
    {
        return $this->teams[$code] ?? throw ValidationException::withMessages(['file' => "Berkas merujuk tim {$code} yang tidak ikut di dalamnya."]);
    }

    private function assertComponents(array $components, string $where): void
    {
        $v = Validator::make(['c' => $components], ['c' => 'array', 'c.*' => 'array', ...ComponentRules::rules('c.*', false)], ComponentRules::messages('c.*'));
        if ($v->fails()) {
            throw ValidationException::withMessages(['file' => "Isi {$where} tidak sah: ".$v->errors()->first()]);
        }
    }
}
