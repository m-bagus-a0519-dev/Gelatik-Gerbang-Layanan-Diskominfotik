<?php

namespace App\Workflow;

use App\Support\CatalogOptions;
use Illuminate\Validation\Rule;

/**
 * Aturan validasi bentuk komponen kartu, dipakai bersama editor paket (PackageController) dan kartu layanan di
 * penyusun (ServiceBuilderController). Setiap kunci yang disimpan wajib punya aturan, karena validate() membuang
 * kunci tanpa aturan (penyebab temuan B-2).
 */
final class ComponentRules
{
    public const INPUT_TYPES = ['note', 'text', 'upload', 'choice', 'multi', 'date', 'time', 'number', 'url', 'email', 'toggle', 'table'];

    /** Jenis kolom tabel isian berulang (F-5). */
    public const TABLE_COLUMN_TYPES = ['text', 'number', 'date'];

    /** Komponen tampilan saja: tidak punya nilai dan tidak diisi OPD (F-9). */
    public const DISPLAY_TYPES = ['heading', 'info'];

    /** Jenis yang boleh ditandai rahasia: nilai teks yang bisa disembunyikan setelah tahap selesai. */
    public const SECRET_TYPES = ['text', 'note', 'url'];

    /**
     * @param  string  $p  awalan, mis. "cards.*.components.*"
     * @param  bool  $service  true untuk kartu layanan: boleh punya penerima, tanda periksa, dan rahasia
     * @param  mixed  $templateRule  aturan exists untuk template_id (paket); null = template tidak dipakai
     */
    public static function rules(string $p, bool $service, mixed $templateRule = null): array
    {
        $rules = [
            "{$p}.key" => 'required|alpha_dash|max:60', "{$p}.label" => 'required|string|max:1000',
            "{$p}.type" => ['required', Rule::in([...self::INPUT_TYPES, ...self::DISPLAY_TYPES])],
            "{$p}.options" => "required_if:{$p}.type,choice,multi|array|min:1", "{$p}.options.*" => 'string|max:200',
            "{$p}.min" => 'nullable|numeric', "{$p}.max" => "nullable|numeric|gte:{$p}.min",
            "{$p}.unit" => 'nullable|string|max:20', "{$p}.hint" => 'nullable|string|max:300',
            "{$p}.required" => 'boolean',
            "{$p}.field" => ['nullable', Rule::in(array_keys(config('workflow.standard_fields')))],
            "{$p}.prefill" => ['nullable', Rule::in(array_keys(config('workflow.prefill_sources')))],
            "{$p}.accept" => 'nullable|array', "{$p}.accept.*" => Rule::in(array_keys(config('workflow.upload_types'))),
            "{$p}.max_kb" => 'nullable|integer|min:1|max:'.config('portal.max_upload_kb'),
            "{$p}.template_id" => $templateRule ?? 'nullable|integer|exists:document_templates,id',
            "{$p}.columns" => "required_if:{$p}.type,table|array|min:1|max:8", "{$p}.columns.*.key" => 'required|alpha_dash|max:40|distinct',
            "{$p}.columns.*.label" => 'required|string|max:100', "{$p}.columns.*.type" => ['required', Rule::in(self::TABLE_COLUMN_TYPES)],
            "{$p}.max_rows" => 'nullable|integer|min:1|max:100',
            "{$p}.show_if" => 'nullable|array', "{$p}.show_if.key" => "required_with:{$p}.show_if|nullable|alpha_dash|max:60", "{$p}.show_if.value" => 'nullable',
        ];
        if ($service) {
            $rules += [
                "{$p}.recipients" => 'nullable|array', "{$p}.recipients.*" => 'string|max:40',
                "{$p}.verify" => 'boolean', "{$p}.verify_hint" => 'nullable|string|max:500',
                "{$p}.secret" => 'boolean', "{$p}.as_title" => 'boolean',
            ];
        }

        return $rules;
    }

    public static function messages(string $p): array
    {
        return ["{$p}.columns.required_if" => 'Tabel isian perlu minimal satu kolom.', "{$p}.options.required_if" => 'Isian pilihan perlu minimal satu opsi.', "{$p}.max.gte" => 'Maksimum harus lebih besar dari minimum.'];
    }

    /** Pilihan untuk editor kartu (paket dan kartu layanan) di React. */
    public static function options(): array
    {
        return ['standardFields' => config('workflow.standard_fields'), 'prefillSources' => config('workflow.prefill_sources'),
            'uploadTypes' => array_keys(config('workflow.upload_types')), 'maxUploadKb' => (int) config('portal.max_upload_kb'),
            'catalogSources' => CatalogOptions::SOURCES];
    }

    public static function isDisplay(array $c): bool
    {
        return in_array($c['type'] ?? '', self::DISPLAY_TYPES, true);
    }

    /** Ekstensi yang diterima isian unggah, atau [] bila bebas. */
    public static function extensions(array $c): array
    {
        $types = config('workflow.upload_types');

        return collect($c['accept'] ?? [])->flatMap(fn ($k) => $types[$k] ?? [])->unique()->values()->all();
    }
}
