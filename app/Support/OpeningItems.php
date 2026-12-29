<?php

namespace App\Support;

use App\Models\CardInstance;
use App\Models\ServiceRequest;
use App\Workflow\Definition;
use App\Workflow\ItemOffer;
use Illuminate\Validation\ValidationException;

/**
 * Item kebutuhan yang ditawarkan di kartu pembuka fase (fase yang dibuka OPD): data untuk tampilan kartu dan
 * pemeriksaan server sebelum item disimpan. Item fase pertama tetap lewat formulir pengajuan.
 */
final class OpeningItems
{
    /** Tawaran item untuk kartu pembuka, atau null bila fase itu tidak menawarkan item. */
    public static function offer(ServiceRequest $r, CardInstance $card): ?array
    {
        $def = Definition::of($r->version);
        $phase = $card->stage ? $def->phase($card->stage->phase_key) : null;
        $groups = $phase ? ApplyFormPresenter::itemGroups($def, $phase) : [];

        return $groups ? ['groups' => $groups, 'catalogs' => CatalogOptions::lists(ApplyFormPresenter::catalogSources($groups), $r->opd)] : null;
    }

    public static function validate(ServiceRequest $r, CardInstance $card, array $items): void
    {
        $def = Definition::of($r->version);
        $phase = $card->stage ? $def->phase($card->stage->phase_key) : null;
        $errors = [];
        foreach ($items as $i => $it) {
            $item = $phase ? ItemOffer::find($def, $phase, (int) $it['package_item_id'], (string) $it['stage_key']) : null;
            if (! $item) {
                $errors["items.{$i}"] = 'Item tidak ditawarkan di bagian ini.';

                continue;
            }
            foreach ($item->fields ?? [] as $f) {
                $val = $it['data'][$f['key']] ?? null;
                if (! empty($f['required']) && blank($val)) {
                    $errors["items.{$i}.{$f['key']}"] = "{$f['label']} wajib diisi.";
                } elseif ($f['type'] === 'catalog' && filled($val) && ! CatalogOptions::allows($item->catalog_source ?: CatalogOptions::DEFAULT, (int) $val, $r->opd)) {
                    $errors["items.{$i}.{$f['key']}"] = "Pilihan {$f['label']} tidak ada di daftar.";
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
