<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\RequestItem;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Support\Access;
use App\Support\PackagePresenter;
use App\Support\CatalogOptions;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use App\Workflow\TeamTaskRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Paket layanan tim: item, kartu, dan template dokumen. Diubah anggota unit pemiliknya (atau pengelola paket yang
 * ditunjuk koordinator); admin website, pimpinan, dan koordinator hanya melihat (Access::canManagePackage/canViewPackage).
 */
class PackageController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $teams = Team::with(['packages.items', 'packages.cards', 'parent'])
            ->when(! $u->hasRole(Role::Superadmin, Role::AdminWeb, Role::Pimpinan) && ! $u->hasAllTeamSupervision(),
                fn ($q) => $q->whereIn('id', $u->visibleTeamIds() ?: [0]))
            ->orderBy('parent_id')->orderBy('name')->get();

        return Inertia::render('Packages/Index', [
            'teams' => $teams->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'full_name' => $t->fullName(), 'code' => $t->code, 'color' => $t->color,
                'can_manage' => Access::canManagePackage($u, new Package(['team_id' => $t->id])),
                'packages' => $t->packages->map(fn ($p) => [
                    'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'description' => $p->description, 'is_active' => $p->is_active,
                    'items' => $p->items->count(), 'cards' => $p->cards->count(),
                    'card_kinds' => $p->cards->groupBy('show_when')->map->count(),
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['team_id' => 'required|exists:teams,id', 'name' => 'required|string|max:200']);
        $team = Team::findOrFail($d['team_id']);
        abort_unless(Access::canManagePackage($request->user(), new Package(['team_id' => $team->id])), 403);
        $p = Package::create(['team_id' => $team->id, 'name' => $d['name'], 'code' => Str::slug($team->code.'-'.$d['name']).'-'.Str::lower(Str::random(4))]);
        self::auditAs($request->user(), $team, fn () => Activity::log(null, 'package_created', "Tugas tim {$p->name} dibuat untuk {$team->name}.", true));

        return redirect("/paket/{$p->id}");
    }

    public function edit(Request $request, Package $package)
    {
        abort_unless(Access::canViewPackage($request->user(), $package), 403);
        $package->load(['items', 'cards', 'team']);

        return Inertia::render('Packages/Edit', PackagePresenter::edit($package, $request->user()));
    }

    /** Simpan seluruh isi paket sekaligus (item dan kartu dikirim sebagai array dari editor). */
    public function update(Request $request, Package $package)
    {
        abort_unless(Access::canManagePackage($request->user(), $package), 403);
        $this->dropEmptyOptions($request);
        $d = $request->validate([
            'name' => 'required|string|max:200', 'description' => 'nullable|string|max:2000', 'is_active' => 'boolean',
            'items' => 'array', 'items.*.id' => 'nullable|integer', 'items.*.name' => 'required|string|max:200',
            'items.*.description' => 'nullable|string', 'items.*.catalog_source' => ['nullable', Rule::in(array_keys(CatalogOptions::SOURCES))], 'items.*.fields' => 'array',
            'items.*.fields.*.key' => 'required|alpha_dash', 'items.*.fields.*.label' => 'required|string', 'items.*.fields.*.type' => 'required|in:text,textarea,select,catalog',
            // Setiap kunci yang disimpan wajib punya aturan: validate() membuang kunci tanpa aturan (penyebab B-2).
            'items.*.fields.*.required' => 'boolean',
            'items.*.fields.*.options' => 'required_if:items.*.fields.*.type,select|array|min:1', 'items.*.fields.*.options.*' => 'string|max:200',
            'outputs' => 'array', 'outputs.*.key' => 'required|alpha_dash|max:60|distinct', 'outputs.*.label' => 'required|string|max:200',
            'outputs.*.required' => 'boolean', 'outputs.*.official' => 'boolean',
            'inputs' => 'array', 'inputs.*' => ['string', 'max:120', 'regex:/^[a-z0-9_-]+:[A-Za-z0-9_-]+$/'],
            ...TeamTaskRules::rules(),
            'cards' => 'array', 'cards.*.id' => 'nullable|integer', 'cards.*.title' => 'required|string|max:200', 'cards.*.description' => 'nullable|string',
            'cards.*.kind' => 'required|in:request,info', 'cards.*.show_when' => 'required|in:submission,stage_start,manual,complete',
            'cards.*.components' => 'array',
            ...ComponentRules::rules('cards.*.components.*', false,
                ['nullable', 'integer', Rule::exists('document_templates', 'id')->whereIn('team_id', $package->team->familyIds())]),
        ], [
            ...ComponentRules::messages('cards.*.components.*'),
            'items.*.fields.*.options.required_if' => 'Isian pilihan perlu minimal satu opsi.',
        ], ['items.*.name' => 'nama item', 'cards.*.title' => 'judul formulir', 'cards.*.components.*.label' => 'label komponen', 'items.*.fields.*.label' => 'label isian'] + TeamTaskRules::attributes());

        if ($problem = TeamTaskRules::check($package, $d)) {
            return back()->withErrors(['parts' => $problem]);
        }
        // Kebutuhan yang dipilih dari hasil kerja tim lain menjadi masukan paket (dibaca mesin alur).
        if (isset($d['needs'])) {
            $d['inputs'] = TeamTaskRules::inputsFrom($d['needs']);
        }

        if (! ($d['is_active'] ?? true) && ($used = self::publishedUsers($package))) {
            return back()->with('error', 'Tugas tim masih dipakai layanan terbit ('.implode(', ', $used).'). Terbitkan versi layanan tanpa tugas ini dulu.');
        }
        DB::transaction(function () use ($package, $d) {
            // Setiap simpanan menjadi versi paket baru; layanan terbit tetap memakai salinan saat terbit.
            $package->update(['name' => $d['name'], 'description' => $d['description'] ?? null, 'is_active' => $d['is_active'] ?? true, 'version' => $package->version + 1]
                + array_map('array_values', array_intersect_key($d, array_flip(['outputs', 'inputs', 'needs', 'parts']))));
            $keepItems = [];
            foreach ($d['items'] ?? [] as $i => $it) {
                $row = ['name' => $it['name'], 'description' => $it['description'] ?? null, 'catalog_source' => $it['catalog_source'] ?? null, 'fields' => $it['fields'] ?? [], 'position' => $i];
                $item = ! empty($it['id']) ? tap(PackageItem::where('package_id', $package->id)->findOrFail($it['id']))->update($row) : PackageItem::create($row + ['package_id' => $package->id]);
                $keepItems[] = $item->id;
            }
            // 8a: Kebutuhan jenis "catalog" otomatis disinkronkan ke PackageItem agar pilihan katalog & DecideItem berjalan mulus.
            $needsUpdated = $d['needs'] ?? null;
            if (is_array($needsUpdated)) {
                $changed = false;
                foreach ($needsUpdated as $ni => $need) {
                    if (($need['kind'] ?? 'data') !== 'catalog') {
                        continue;
                    }
                    $src = $need['catalog_source'] ?? CatalogOptions::DEFAULT;
                    $existing = ! empty($need['legacy_item_id'])
                        ? PackageItem::where('package_id', $package->id)->find($need['legacy_item_id'])
                        : PackageItem::where('package_id', $package->id)->where('name', $need['label'])->first();
                    if ($existing) {
                        $existing->update(['name' => $need['label'], 'catalog_source' => $src]);
                        $keepItems[] = $existing->id;
                        if (($need['legacy_item_id'] ?? null) !== $existing->id) {
                            $needsUpdated[$ni]['legacy_item_id'] = $existing->id;
                            $changed = true;
                        }
                    } else {
                        $created = PackageItem::create([
                            'package_id' => $package->id,
                            'name' => $need['label'],
                            'catalog_source' => $src,
                            'fields' => [['key' => 'catalog_app_id', 'label' => $need['label'], 'type' => 'catalog', 'required' => true]],
                            'position' => count($keepItems),
                        ]);
                        $keepItems[] = $created->id;
                        $needsUpdated[$ni]['legacy_item_id'] = $created->id;
                        $changed = true;
                    }
                }
                if ($changed) {
                    $package->update(['needs' => array_values($needsUpdated)]);
                }
            }
            // Item yang sudah dipakai permohonan tidak dihapus agar riwayat tetap utuh.
            PackageItem::where('package_id', $package->id)->whereNotIn('id', $keepItems)
                ->whereNotIn('id', RequestItem::select('package_item_id'))->delete();
            $keepCards = [];
            foreach ($d['cards'] ?? [] as $i => $c) {
                $row = ['title' => $c['title'], 'description' => $c['description'] ?? null, 'kind' => $c['kind'], 'show_when' => $c['show_when'], 'components' => $c['components'] ?? [], 'position' => $i];
                $card = ! empty($c['id']) ? tap(Card::where('package_id', $package->id)->findOrFail($c['id']))->update($row) : Card::create($row + ['package_id' => $package->id]);
                $keepCards[] = $card->id;
            }
            Card::where('package_id', $package->id)->whereNotIn('id', $keepCards)->delete();
        });
        self::auditAs($request->user(), $package->team, fn () => Activity::log(null, 'package_updated', "Tugas tim {$package->name} diperbarui.", true));

        return back()->with('success', "Tugas tim disimpan sebagai versi {$package->fresh()->version}. Layanan terbit memakai perubahan ini setelah admin website menerbitkan versi layanan berikutnya.");
    }

    /** Nama layanan terbit yang memakai paket ini. */
    public static function publishedUsers(Package $package): array
    {
        return ServiceVersion::with('service')->where('status', 'published')->get()
            ->filter(fn ($v) => in_array($package->code, array_column(Definition::of($v)->allTeamStages(), 'package'), true))
            ->map(fn ($v) => $v->service->name)->unique()->values()->all();
    }

    /** Editor mengirim baris opsi yang masih kosong (sedang diketik); buang sebelum validasi. */
    private function dropEmptyOptions(Request $request): void
    {
        $clean = fn (array $rows, string $sub) => array_map(function ($row) use ($sub) {
            if (is_array($row) && is_array($row[$sub] ?? null)) {
                $row[$sub] = array_map(function ($c) {
                    if (is_array($c) && is_array($c['options'] ?? null)) {
                        $c['options'] = array_values(array_filter(array_map(fn ($o) => is_string($o) ? trim($o) : $o, $c['options']), fn ($o) => $o !== null && $o !== ''));
                    }

                    return $c;
                }, $row[$sub]);
            }

            return $row;
        }, $rows);
        $request->merge([
            'cards' => $clean((array) $request->input('cards', []), 'components'),
            'items' => $clean((array) $request->input('items', []), 'fields'),
        ]);
    }

    public function storeTemplate(Request $request, Package $package)
    {
        abort_unless(Access::canManagePackage($request->user(), $package), 403);
        $d = $request->validate(['name' => 'required|string|max:200', 'file' => 'required|file|mimes:doc,docx,xls,xlsx,pdf,odt,ods|max:'.config('portal.max_upload_kb'), 'replace_id' => 'nullable|integer']);
        $file = $request->file('file');
        $path = $file->store('template');
        if (! empty($d['replace_id'])) {
            // Versi baru = baris baru. Kartu yang sudah tampil tetap menunjuk versi lama (aturan AB-09).
            $old = DocumentTemplate::where('team_id', $package->team_id)->findOrFail($d['replace_id']);
            $t = DocumentTemplate::create(['team_id' => $old->team_id, 'name' => $d['name'], 'version' => $old->version + 1, 'path' => $path, 'original_name' => $file->getClientOriginalName()]);
            $old->update(['is_active' => false]);
            // Kartu tim sekeluarga yang memakai template ini ikut pindah ke versi baru.
            foreach (Card::whereHas('package', fn ($q) => $q->whereIn('team_id', $package->team->familyIds()))->get() as $card) {
                $comps = collect($card->components)->map(fn ($c) => ($c['template_id'] ?? null) == $old->id ? array_merge($c, ['template_id' => $t->id]) : $c)->all();
                $card->update(['components' => $comps]);
            }
            $msg = "Template diperbarui ke versi {$t->version}.";
        } else {
            DocumentTemplate::create(['team_id' => $package->team_id, 'name' => $d['name'], 'path' => $path, 'original_name' => $file->getClientOriginalName()]);
            $msg = 'Template ditambahkan.';
        }
        self::auditAs($request->user(), $package->team, fn () => Activity::log(null, 'template', "Template \"{$d['name']}\" diunggah untuk {$package->team->name}.", true));

        return back()->with('success', $msg);
    }

    /** Catat keterangan "oleh admin website/superadmin X untuk tim Y" bila diubah bukan oleh anggota tim itu. */
    private static function auditAs(\App\Models\User $u, Team $team, callable $log): void
    {
        $own = in_array($team->id, $u->workTeamIds(), true);
        if (! $own && $u->role === Role::AdminWeb) {
            Activity::$onBehalf = "oleh admin website {$u->name} untuk {$team->name}";
        } elseif (! $own && $u->isSuperadmin()) {
            Activity::$onBehalf = "oleh superadmin {$u->name} untuk {$team->name}";
        }
        try {
            $log();
        } finally {
            Activity::$onBehalf = null;
        }
    }
}
