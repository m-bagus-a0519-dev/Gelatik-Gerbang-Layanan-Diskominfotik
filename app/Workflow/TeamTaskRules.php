<?php

namespace App\Workflow;

use App\Models\Package;
use App\Models\Team;

/**
 * Aturan bentuk tugas tim (paket), dipakai PackageController::update: dua tulisan biasa (detail permintaan dan syarat, docs/28 R0)
 * yang dibaca orang dan tidak dicocokkan sistem, serta "bagian sub-tim". Daftar kebutuhan lama (`needs`) hanya disalin ke tulisan.
 */
final class TeamTaskRules
{
    public static function rules(): array
    {
        return [
            'request_detail' => 'nullable|string|max:4000', 'requirements' => 'nullable|string|max:4000',
            'parts' => 'array|max:20', 'parts.*.key' => 'required|alpha_dash|max:60|distinct', 'parts.*.name' => 'required|string|max:200',
            'parts.*.team_id' => 'required|integer', 'parts.*.outputs' => 'array', 'parts.*.outputs.*' => 'string|max:60',
        ];
    }

    public static function attributes(): array
    {
        return ['request_detail' => 'detail permintaan', 'requirements' => 'syarat', 'parts.*.name' => 'nama bagian', 'parts.*.team_id' => 'sub-tim pemegang'];
    }

    /** Pesan galat bila isi bagian saling bertentangan; null bila sah. */
    public static function check(Package $package, array $d): ?string
    {
        $outputs = collect($d['outputs'] ?? $package->outputs ?? []);
        $keys = $outputs->pluck('key');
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

    /**
     * Tulisan dari daftar kebutuhan lama: yang dari OPD menjadi detail permintaan, yang dari tim lain menjadi syarat.
     *
     * @return array{request_detail: ?string, requirements: ?string}
     */
    public static function textsFrom(array $needs): array
    {
        $lines = fn (bool $fromTeam) => implode("\n", array_map(fn ($n) => '- '.$n['label'].($fromTeam ? ' (dari tim lain)' : ''),
            array_filter($needs, fn ($n) => ! empty($n['from']) === $fromTeam && filled($n['label'] ?? null)))) ?: null;

        return ['request_detail' => $lines(false), 'requirements' => $lines(true)];
    }
}
