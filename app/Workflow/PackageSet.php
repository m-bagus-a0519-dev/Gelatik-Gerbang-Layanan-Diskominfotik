<?php

namespace App\Workflow;

use App\Models\Card;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * Paket yang berlaku untuk satu versi layanan (Fitur baris 41). Versi terbit membaca salinan paket yang diambil saat
 * terbit, jadi perubahan paket oleh tim baru berlaku setelah admin website menerbitkan versi layanan berikutnya.
 * Draf dan versi lama tanpa salinan membaca paket terkini. Kartu dan item dikembalikan sebagai model (id tetap sama).
 */
final class PackageSet
{
    public function __construct(private ?array $snapshot = null) {}

    /** Salinan paket yang dipakai definisi, disimpan di service_versions.package_snapshot saat terbit. */
    public static function take(array $definition): array
    {
        $codes = array_unique(array_filter(array_column((new Definition($definition))->allTeamStages(), 'package')));
        $out = [];
        foreach (Package::with('cards', 'items')->whereIn('code', $codes)->get() as $p) {
            $out[$p->code] = [
                'id' => $p->id, 'team_id' => $p->team_id, 'code' => $p->code, 'name' => $p->name, 'description' => $p->description, 'version' => $p->version,
                'outputs' => $p->outputs ?? [], 'inputs' => $p->inputs ?? [], 'parts' => $p->parts ?? [],
                'request_detail' => $p->request_detail, 'requirements' => $p->requirements,
                'cards' => $p->cards->map(fn ($c) => $c->only(['id', 'package_id', 'title', 'description', 'kind', 'show_when', 'components', 'position']))->all(),
                'items' => $p->items->map(fn ($i) => $i->only(['id', 'package_id', 'name', 'description', 'catalog_source', 'fields', 'position']))->all(),
            ];
        }

        return $out;
    }

    public function frozen(): bool
    {
        return $this->snapshot !== null;
    }

    public function package(string $code): ?Package
    {
        if (! $this->frozen()) {
            return Package::with('team')->where('code', $code)->first();
        }
        $d = $this->snapshot[$code] ?? null;
        if (! $d) {
            return null;
        }
        $p = (new Package)->forceFill(array_diff_key($d, array_flip(['cards', 'items'])));
        $p->exists = true;

        return $p->setRelation('team', Team::find($d['team_id']));
    }

    /** @return Collection<int, Card> */
    public function cards(string $code, string|array|null $showWhen = null): Collection
    {
        $when = $showWhen === null ? null : (array) $showWhen;
        if (! $this->frozen()) {
            return Card::whereHas('package', fn ($q) => $q->where('code', $code))->when($when, fn ($q) => $q->whereIn('show_when', $when))->orderBy('position')->get();
        }

        return collect($this->snapshot[$code]['cards'] ?? [])
            ->filter(fn ($c) => $when === null || in_array($c['show_when'], $when, true))
            ->sortBy('position')->map(fn ($c) => self::hydrate(new Card, $c))->values();
    }

    public function card(string $code, int $id): ?Card
    {
        return $this->cards($code)->firstWhere('id', $id);
    }

    /** @return Collection<int, PackageItem> item beserta relasi package (dan package.team) */
    public function items(string $code): Collection
    {
        $pkg = $this->package($code);
        if (! $pkg) {
            return collect();
        }
        $items = $this->frozen()
            ? collect($this->snapshot[$code]['items'] ?? [])->sortBy('position')->map(fn ($i) => self::hydrate(new PackageItem, $i))->values()
            : PackageItem::where('package_id', $pkg->id)->orderBy('position')->get();

        return $items->each->setRelation('package', $pkg);
    }

    /** Keluaran paket: [{key, label, required, official}]. */
    public function outputs(string $code): array
    {
        return $this->frozen() ? ($this->snapshot[$code]['outputs'] ?? []) : (Package::where('code', $code)->first()?->outputs ?? []);
    }

    /** Bagian sub-tim paket: [{key, name, team_id, outputs: [kunci]}]. Kosong = tugas tidak dibagi. */
    public function parts(string $code): array
    {
        return $this->frozen() ? ($this->snapshot[$code]['parts'] ?? []) : (Package::where('code', $code)->first()?->parts ?? []);
    }

    /** Masukan paket: ["kodepaket:kunci"]. */
    public function inputs(string $code): array
    {
        return $this->frozen() ? ($this->snapshot[$code]['inputs'] ?? []) : (Package::where('code', $code)->first()?->inputs ?? []);
    }

    private static function hydrate($model, array $attrs)
    {
        $model->forceFill($attrs);
        $model->exists = true;
        $model->syncOriginal();

        return $model;
    }
}
