<?php

namespace App\Integration;

use App\Http\Requests\SubmitServiceRequest;
use App\Models\Opd;
use App\Models\Service;
use App\Support\ApplyFormPresenter;
use App\Support\CatalogOptions;
use App\Workflow\Definition;
use App\Workflow\ItemOffer;
use Illuminate\Validation\Validator;

/**
 * Pemeriksaan isi pengajuan fase pertama (kebutuhan dan kartu), satu aturan untuk formulir OPD, surat resmi, dan bot.
 * $partial = titipan dari bot: isian yang dikirim diperiksa, yang belum ada dibiarkan karena dilengkapi pemohon nanti.
 */
final class SubmissionCheck
{
    public static function run(Validator $v, Service $service, ?Opd $opd, array $items, array $cards, callable $file, bool $partial = false): void
    {
        $def = Definition::of($service->activeVersion);
        $first = $def->phases()[0];
        if (! $items && ! $partial && $service->require_items && ItemOffer::forPhase($def, $first)) {
            $v->errors()->add('items', 'Pilih minimal satu kebutuhan.');
        }
        foreach ($items as $i => $it) {
            $item = ItemOffer::find($def, $first, (int) ($it['package_item_id'] ?? 0), (string) ($it['stage_key'] ?? ''));
            if (! $item) {
                $v->errors()->add("items.{$i}", 'Item tidak ditawarkan di layanan ini.');

                continue;
            }
            foreach ($item->fields ?? [] as $f) {
                $val = $it['data'][$f['key']] ?? null;
                if (! $partial && ! empty($f['required']) && blank($val)) {
                    $v->errors()->add("items.{$i}.{$f['key']}", "{$f['label']} wajib diisi.");
                } elseif ($f['type'] === 'catalog' && filled($val) && ! CatalogOptions::allows($item->catalog_source ?: CatalogOptions::DEFAULT, (int) $val, $opd)) {
                    $v->errors()->add("items.{$i}.{$f['key']}", "Pilihan {$f['label']} tidak ada di daftar.");
                }
            }
        }
        $forms = ApplyFormPresenter::submissionCards($def, $first);
        if ($partial) {
            $forms = array_map(fn ($c) => ['components' => array_map(fn ($x) => ['required' => false] + $x, $c['components'])] + $c, $forms);
        }
        SubmitServiceRequest::checkCards($v, $forms, $cards, $file);
    }
}
