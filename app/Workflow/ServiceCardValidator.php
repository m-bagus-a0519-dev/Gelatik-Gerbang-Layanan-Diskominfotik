<?php

namespace App\Workflow;

use App\Models\Package;

/**
 * Pemeriksaan kartu layanan dan item per fase sebelum layanan terbit (bagian dari DefinitionValidator).
 * Masalah berlevel "warning" hanya peringatan dan tidak menahan terbit. Cerminnya: resources/js/lib/service-card-validate.ts.
 */
class ServiceCardValidator
{
    public const PASSWORD = '/kata\s*sandi|password|passcode|\bpin\b/i';

    /** Larangan, bukan permintaan: "Akun uji (tanpa kata sandi)", "Jangan tulis kata sandi". */
    private const NO_PASSWORD = '/\b(tanpa|bukan|jangan\s+(tulis|tuliskan|isi|isikan|sertakan|cantumkan|kirim|kirimkan|masukkan))\s+(kata\s*sandi|password|passcode|pin)\b/i';

    public function validate(array $definition): array
    {
        $def = new Definition($definition);
        $issues = [];
        $stages = $def->allTeamStages();
        $teamCodes = array_unique(array_column($stages, 'team'));
        $packages = Package::with('items', 'cards')->whereIn('code', array_column($stages, 'package'))->get()->keyBy('code');
        $itemIds = $packages->flatMap(fn ($p) => $p->items->pluck('id'))->all();
        $cardKeys = [];

        foreach ($def->phases() as $phase) {
            $pk = $phase['key'] ?? '';
            $cards = $phase['service_cards'] ?? [];
            if ($cards && ($phase['opened_by'] ?? '') === 'auto') {
                $issues[] = ['phase' => $pk, 'message' => "Bagian {$phase['name']} dibuka otomatis, jadi tidak bisa punya formulir OPD. Pindahkan isiannya ke bagian sebelumnya."];
            }
            foreach ($cards as $c) {
                $issues = [...$issues, ...$this->card($c, $pk, $teamCodes, $cardKeys)];
            }
            foreach ($phase['items'] ?? [] as $id) {
                if (! in_array($id, $itemIds, true)) {
                    $issues[] = ['phase' => $pk, 'message' => "Bagian {$phase['name']} menawarkan item yang tugas timnya tidak dipakai di alur ini."];
                }
            }
            $issues = [...$issues, ...$this->partlyCovered($def, $phase, $packages)];
        }
        // Formulir "tanya saat tim mulai" terbagi ke beberapa tahap; periksa sebagai satu formulir per kunci.
        $later = [];
        foreach ($stages as $st) {
            if ($c = $st['start_card'] ?? null) {
                $later[$c['key']] ??= ['components' => []] + $c;
                $later[$c['key']]['components'] = array_merge($later[$c['key']]['components'], $c['components']);
                $later[$c['key']]['phase'] = $st['phase'];
            }
        }
        foreach ($later as $c) {
            $issues = [...$issues, ...$this->card($c, $c['phase'], $teamCodes, $cardKeys)];
        }
        if (array_filter($def->phases(), fn ($p) => array_key_exists('items', $p))) {
            $offered = array_merge(...array_map(fn ($p) => $p['items'] ?? [], $def->phases()));
            foreach ($packages as $pkg) {
                foreach ($pkg->items as $item) {
                    if (! in_array($item->id, $offered, true)) {
                        $issues[] = ['level' => 'warning', 'message' => "Item \"{$item->name}\" ({$pkg->name}) tidak ditawarkan di bagian mana pun."];
                    }
                }
            }
        }

        return $issues;
    }

    private function card(array $c, string $pk, array $teamCodes, array &$cardKeys): array
    {
        $issues = [];
        $title = $c['title'] ?? '';
        $key = $c['key'] ?? '';
        $at = fn (string $m) => ['phase' => $pk, 'card' => $key, 'message' => $m];
        if ($key === '' || in_array($key, $cardKeys, true)) {
            $issues[] = $at("Kunci formulir \"{$title}\" kosong atau ganda.");
        }
        $cardKeys[] = $key;
        if (trim($title) === '') {
            $issues[] = $at('Formulir layanan perlu judul.');
        }
        $comps = $c['components'] ?? [];
        if (! array_filter($comps, fn ($x) => ! ComponentRules::isDisplay($x))) {
            $issues[] = $at("Formulir layanan \"{$title}\" belum punya isian.");
        }
        $keys = [];
        foreach ($comps as $comp) {
            $label = $comp['label'] ?? '';
            $ck = $comp['key'] ?? '';
            if ($ck === '' || in_array($ck, $keys, true)) {
                $issues[] = $at("Isian \"{$label}\" di formulir \"{$title}\" perlu kunci unik.");
            }
            $keys[] = $ck;
            if (trim($label) === '') {
                $issues[] = $at("Ada isian tanpa label di formulir \"{$title}\".");
            }
            if (in_array($comp['type'] ?? '', ['choice', 'multi'], true) && empty($comp['options'])) {
                $issues[] = $at("Isian pilihan \"{$label}\" belum punya opsi.");
            }
            if (! empty($comp['secret']) && ! in_array($comp['type'] ?? '', ComponentRules::SECRET_TYPES, true)) {
                $issues[] = $at("Isian \"{$label}\" tidak bisa ditandai rahasia; hanya isian teks atau tautan.");
            }
            if (empty($comp['secret']) && ! ComponentRules::isDisplay($comp) && preg_match(self::PASSWORD, preg_replace(self::NO_PASSWORD, '', $label))) {
                $issues[] = $at("Isian \"{$label}\" meminta kata sandi. Tandai sebagai rahasia.");
            }
            if (! empty($comp['show_if']['key'])) {
                $src = collect($comps)->firstWhere('key', $comp['show_if']['key']);
                if (! $src || ! in_array($src['type'] ?? '', ['toggle', 'choice', 'multi'], true) || $src['key'] === $ck) {
                    $issues[] = $at("Isian \"{$label}\" bergantung pada isian yang bukan ya/tidak atau pilihan di formulir \"{$title}\".");
                }
            }
            foreach ($comp['recipients'] ?? [] as $code) {
                if (! in_array($code, $teamCodes, true)) {
                    $issues[] = $at("Penerima isian \"{$label}\" adalah tim yang tidak punya langkah di alur ini ({$code}).");
                }
            }
        }

        return $issues;
    }

    /** Peringatan: kartu paket tetap muncul karena sebagian isian wajibnya belum disediakan kartu layanan. */
    private function partlyCovered(Definition $def, array $phase, $packages): array
    {
        $fields = $def->fieldsUpTo($phase['key']);
        if (! $fields) {
            return [];
        }
        $issues = [];
        foreach ($phase['stages'] ?? [] as $st) {
            foreach ($packages[$st['package'] ?? '']?->cards ?? [] as $card) {
                if (! in_array($card->show_when, empty($st['asked_up_front']) ? ['submission', 'stage_start'] : ['submission'], true) || $card->kind !== 'request' || ServiceCards::covers($fields, $card->components ?? [])) {
                    continue;
                }
                $comps = $card->components ?? [];
                $some = array_filter($comps, fn ($x) => ! empty($x['field']) && in_array($x['field'], $fields, true));
                $missing = array_filter($comps, fn ($x) => ! empty($x['required']) && ! ComponentRules::isDisplay($x) && ! in_array($x['field'] ?? null, $fields, true));
                if ($some && $missing) {
                    $issues[] = ['level' => 'warning', 'phase' => $phase['key'], 'stage' => $st['key'],
                        'message' => "Formulir tugas tim \"{$card->title}\" ({$st['name']}) tetap muncul ke OPD karena isian wajib \"".implode('", "', array_column($missing, 'label')).'" belum ada di formulir OPD.'];
                }
            }
        }

        return $issues;
    }
}
