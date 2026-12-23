<?php

namespace App\Workflow;

use App\Models\Package;
use App\Models\Team;

/**
 * Aturan bentuk "kebutuhan" dan "bagian sub-tim" pada tugas tim (paket), dipakai PackageController::update.
 * Kebutuhan ditulis sebagai apa yang dibutuhkan; yang dipilih dari hasil kerja tim lain menyimpan rujukannya di `from`,
 * dan rujukan itu menjadi `inputs` yang dibaca mesin alur. Sumber per layanan dihitung dari alur (TaskUsage), bukan disimpan.
 */
final class TeamTaskRules
{
    public static function rules(): array
    {
        return [
            'needs' => 'array|max:40', 'needs.*.key' => 'required|alpha_dash|max:60|distinct', 'needs.*.label' => 'required|string|max:200',
            'needs.*.from' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_-]+:[A-Za-z0-9_-]+$/'],
            'needs.*.kind' => 'nullable|in:data,catalog',
            'needs.*.catalog_source' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\CatalogOptions::SOURCES))],
            'needs.*.when' => 'nullable|in:submission,stage_start',
            'needs.*.legacy_item_id' => 'nullable|integer',
            'parts' => 'array|max:20', 'parts.*.key' => 'required|alpha_dash|max:60|distinct', 'parts.*.name' => 'required|string|max:200',
            'parts.*.team_id' => 'required|integer', 'parts.*.outputs' => 'array', 'parts.*.outputs.*' => 'string|max:60',
        ];
    }

    public static function attributes(): array
    {
        return ['needs.*.label' => 'nama kebutuhan', 'parts.*.name' => 'nama bagian', 'parts.*.team_id' => 'sub-tim pemegang'];
    }

    /** Pesan galat bila isi kebutuhan/bagian saling bertentangan; null bila sah. */
    public static function check(Package $package, array $d): ?string
    {
        $outputs = collect($d['outputs'] ?? $package->outputs ?? []);
        $keys = $outputs->pluck('key');
        foreach ($d['needs'] ?? [] as $n) {
            $from = $n['from'] ?? null;
            if ($from && ! self::refExists($from, $package)) {
                return "Kebutuhan \"{$n['label']}\" merujuk hasil kerja yang tidak ada atau milik tugas ini sendiri.";
            }
        }
        $parts = $d['parts'] ?? [];
        if (! $parts) {
            return null;
        }
        $children = Team::where('parent_id', $package->team_id)->pluck('id')->all();
        $used = [];
        foreach ($parts as $p) {
            if (! in_array((int) $p['team_id'], $children, true)) {
                return "Bagian \"{$p['name']}\" harus dipegang sub-tim dari {$package->team->name}.";
            }
            foreach ($p['outputs'] ?? [] as $k) {
                if (! $keys->contains($k)) {
                    return "Bagian \"{$p['name']}\" memakai hasil kerja yang tidak ada.";
                }
                if (isset($used[$k])) {
                    return 'Satu hasil kerja hanya boleh dipegang satu bagian; hasil terpisah dibuat sebagai bagian terpisah.';
                }
                $used[$k] = true;
            }
        }
        // Hasil wajib tanpa bagian tidak bisa dikirim siapa pun karena tahap selesai lewat bagian.
        $orphan = $outputs->first(fn ($o) => ! empty($o['required']) && ! isset($used[$o['key']]));

        return $orphan ? "Hasil wajib \"{$orphan['label']}\" belum dipegang bagian mana pun." : null;
    }

    /** Rujukan hasil kerja tim lain yang dibutuhkan (nilai kolom `inputs`). */
    public static function inputsFrom(array $needs): array
    {
        return array_values(array_unique(array_filter(array_column($needs, 'from'))));
    }

    /** Kebutuhan paket; paket lama (hanya `inputs`) diterjemahkan dari rujukan hasil kerja tim lain. */
    public static function needsOf(Package $p): array
    {
        if ($p->needs !== null) {
            return $p->needs;
        }

        return collect($p->inputs ?? [])->map(function ($ref) {
            [$code, $key] = explode(':', $ref, 2);
            $label = collect(Package::where('code', $code)->value('outputs') ?? [])->firstWhere('key', $key)['label'] ?? null;

            return $label ? ['key' => str_replace(':', '_', $ref), 'label' => $label, 'from' => $ref] : null;
        })->filter()->values()->all();
    }

    private static function refExists(string $ref, Package $own): bool
    {
        [$code, $key] = explode(':', $ref, 2);
        if ($code === $own->code) {
            return false;
        }

        return collect(Package::where('code', $code)->value('outputs') ?? [])->contains('key', $key);
    }
}
