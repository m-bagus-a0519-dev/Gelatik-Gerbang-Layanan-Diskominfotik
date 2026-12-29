<?php

namespace Modules\Api\Support;

use App\Models\Opd;
use App\Models\Service;
use App\Support\ApplyFormPresenter;
use App\Workflow\ComponentRules;
use App\Support\Uploads;

/** Layanan dan formulirnya dalam bentuk yang mudah ditanyakan bot satu per satu. Petunjuk internal tidak ikut. */
final class BotForm
{
    public const MODES = [
        'intake' => 'Butuh akun. Berkas diterima sebagai titipan, lalu pemohon membuat akun dan menghubungi Tim Verifikasi.',
        'full' => 'Bisa diajukan sampai selesai tanpa akun.',
    ];

    public static function service(Service $s): array
    {
        return ['kode' => $s->code, 'nama' => $s->name, 'kategori' => $s->category, 'keterangan' => $s->description, 'perkiraan' => $s->estimate_label,
            'mode' => $s->bot_mode === 'full' ? 'sampai_selesai' : 'butuh_akun', 'penjelasan_mode' => self::MODES[$s->bot_mode]];
    }

    public static function detail(Service $s, ?Opd $opd): array
    {
        $f = ApplyFormPresenter::form($s, null, $opd);

        return self::service($s) + [
            'kartu' => array_map(fn ($c) => ['id' => (string) $c['id'], 'judul' => $c['title'], 'keterangan' => $c['description'], 'isian' => self::fields($c['components'], $s)], $f['cards']),
            'judul_wajib' => $f['service']['title_from'] === null,
            'kebutuhan_wajib' => $f['service']['require_items'],
            'kebutuhan' => array_map(fn ($g) => ['langkah' => $g['stage_key'], 'nama' => $g['stage'], 'tim' => $g['team'], 'keterangan' => $g['description'],
                'item' => array_map(fn ($i) => ['item_id' => $i['id'], 'nama' => $i['name'], 'keterangan' => $i['description'],
                    'isian' => array_map(fn ($x) => array_filter(['kunci' => $x['key'], 'label' => $x['label'], 'jenis' => $x['type'], 'pilihan' => $x['options'] ?? null,
                        'pilihan_dari' => $x['type'] === 'catalog' ? $i['catalog_source'] : null], fn ($v) => $v !== null) + ['wajib' => (bool) ($x['required'] ?? false)], $i['fields'])], $g['items'])], $f['itemGroups']),
            'katalog' => array_map(fn ($l) => array_map(fn ($a) => ['id' => $a['id'], 'nama' => $a['label'], 'opd' => $a['opd']], $l), $f['catalogs']),
        ];
    }

    /** Isian satu kartu. $s diisi untuk formulir pengajuan (tautan templat); kosong untuk kartu di tengah proses. */
    public static function fields(array $components, ?Service $s = null): array
    {
        return array_values(array_map(fn ($c) => array_filter([
            'kunci' => $c['key'], 'label' => $c['label'], 'jenis' => $c['type'], 'pilihan' => $c['options'] ?? null, 'petunjuk' => $c['hint'] ?? null,
            'minimum' => $c['min'] ?? null, 'maksimum' => $c['max'] ?? null, 'satuan' => $c['unit'] ?? null,
            'jenis_berkas' => $c['type'] === 'upload' ? (ComponentRules::extensions($c) ?: null) : null, 'maks_kb' => $c['type'] === 'upload' ? min(array_filter([(int) ($c['max_kb'] ?? 0), Uploads::maxKb()])) : null,
            'kolom' => isset($c['columns']) ? array_map(fn ($x) => ['kunci' => $x['key'], 'label' => $x['label'], 'jenis' => $x['type']], $c['columns']) : null,
            'tampil_bila' => ! empty($c['show_if']['key']) ? ['kunci' => $c['show_if']['key'], 'nilai' => $c['show_if']['value'] ?? null] : null,
            'templat' => $s && ! empty($c['template']) ? ['nama' => $c['template']['name'], 'url' => url("/api/v1/layanan/{$s->code}/templat/{$c['template_id']}")] : null,
        ], fn ($v) => $v !== null) + ['wajib' => (bool) ($c['required'] ?? false), 'rahasia' => (bool) ($c['secret'] ?? false)],
            array_filter($components, fn ($c) => ! ComponentRules::isDisplay($c))));
    }
}
