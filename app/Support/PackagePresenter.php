<?php

namespace App\Support;

use App\Http\Controllers\PackageController;
use App\Models\Card;
use App\Models\DocumentTemplate;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use App\Workflow\ComponentRules;

/**
 * Data halaman editor paket: isi paket (tulisan permintaan dan syarat, hasil kerja, kartu, item), template tim sekeluarga,
 * layanan terbit yang memakainya, dan kartu paket lain untuk disalin.
 */
final class PackagePresenter
{
    public static function edit(Package $package, User $u): array
    {
        return [
            'usage' => TaskUsage::for($package),
            'members' => self::members($package),
            'cardOptions' => ComponentRules::options(),
            'package' => [
                'id' => $package->id, 'code' => $package->code, 'name' => $package->name, 'description' => $package->description, 'is_active' => $package->is_active,
                'version' => $package->version, 'outputs' => $package->outputs ?? [],
                'request_detail' => $package->request_detail, 'requirements' => $package->requirements, 'parts' => $package->parts ?? [],
                'subteams' => Team::where('parent_id', $package->team_id)->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->values(),
                'team' => ['id' => $package->team->id, 'name' => $package->team->fullName(), 'color' => $package->team->color],
                'items' => $package->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'description' => $i->description, 'catalog_source' => $i->catalog_source, 'fields' => $i->fields ?? []])->values(),
                'cards' => $package->cards->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'kind' => $c->kind, 'show_when' => $c->show_when, 'components' => $c->components])->values(),
            ],
            // Template milik tim ini (dikelola di tab Template) dan milik tim sekeluarga (hanya bisa dipilih di komponen unggah).
            'templates' => DocumentTemplate::with('team')->whereIn('team_id', $package->team->familyIds())->where('is_active', true)
                ->orderByRaw('team_id = ? desc', [$package->team_id])->orderBy('name')->get()->map(fn ($t) => [
                    'id' => $t->id, 'name' => $t->name, 'version' => $t->version, 'file' => $t->original_name, 'url' => "/template/{$t->id}", 'is_active' => $t->is_active,
                    'own' => $t->team_id === $package->team_id, 'team' => $t->team?->name,
                ]),
            'canEdit' => Access::canManagePackage($u, $package),
            'usedIn' => PackageController::publishedUsers($package),
            // Kartu paket lain untuk disalin sebagai titik awal (F-11).
            'otherCards' => Card::with('package.team')->where('package_id', '!=', $package->id)->orderBy('package_id')->orderBy('position')->get()
                ->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'kind' => $c->kind, 'show_when' => $c->show_when,
                    'package' => $c->package->name, 'team' => $c->package->team->name, 'components' => $c->components ?? []])->values(),
        ];
    }

    /** Anggota tim pemilik tugas dan sub-timnya (tab Anggota): koordinator, anggota, dan pengelola tugas. */
    private static function members(Package $package): array
    {
        return Team::with('members')->whereIn('id', $package->team->familyIds())->orderBy('parent_id')->orderBy('name')->get()->map(fn ($t) => [
            'team' => $t->name, 'is_own' => $t->id === $package->team_id,
            'members' => $t->members->sortBy(fn ($m) => [$m->pivot->role === 'koordinator' ? 0 : 1, $m->name])->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'role' => $m->pivot->role, 'active' => (bool) $m->is_active, 'manager' => (bool) $m->pivot->is_package_manager,
            ])->values()->all(),
        ])->values()->all();
    }
}
