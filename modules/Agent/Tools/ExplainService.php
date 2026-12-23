<?php

namespace Modules\Agent\Tools;

use App\Enums\Role;
use App\Models\Service;
use App\Support\ApplyFormPresenter;
use App\Workflow\ComponentRules;
use Modules\Agent\Support\Caller;

/** jelaskan_layanan: syarat, langkah, dan cara mengajukan satu layanan. */
class ExplainService extends Tool
{
    public function name(): string
    {
        return 'jelaskan_layanan';
    }

    public function description(): string
    {
        return 'Jelaskan satu layanan: syarat dan berkas yang diminta, langkah dan tim yang mengerjakan, serta cara mengajukannya.';
    }

    public function properties(): array
    {
        return ['kode' => ['type' => 'string', 'description' => 'Kode layanan dari cari_layanan, mis. SUB']];
    }

    public function required(): array
    {
        return ['kode'];
    }

    public function run(Caller $c, array $args): array
    {
        $s = Service::where('is_active', true)->whereNotNull('active_version_id')->where('code', self::text($args, 'kode'))->first()
            ?? throw new ToolError('Layanan tidak ditemukan. Cari kodenya dengan cari_layanan.');
        $f = ApplyFormPresenter::form($s);

        return [
            'kode' => $s->code, 'nama' => $s->name, 'penjelasan' => $s->description, 'perkiraan' => $s->estimate_label,
            'syarat' => collect($f['cards'])->flatMap(fn ($card) => array_filter($card['components'], fn ($x) => ! ComponentRules::isDisplay($x)))
                ->map(fn ($x) => ['nama' => $x['label'], 'berupa' => $x['type'] === 'upload' ? 'berkas' : 'isian', 'wajib' => (bool) ($x['required'] ?? false)])->values()->all(),
            'langkah' => collect($s->activeVersion->definition['phases'])->map(fn ($p) => ['bagian' => $p['name'], 'hasil' => $p['result_label'] ?? null,
                'tugas' => array_map(fn ($x) => $x['name'], $p['stages'] ?? [])])->all(),
            'cara_mengajukan' => array_values(array_filter([
                'Login dengan akun OPD, buka Katalog layanan, pilih layanan ini, lalu Ajukan.',
                $s->allow_letter ? 'Kirim surat resmi ke Tim Verifikasi; petugas yang menginputnya.' : null,
                $s->bot_mode !== 'none' ? 'Lewat bot layanan resmi'.($s->bot_mode === 'intake' ? ', lalu dilanjutkan dengan akun OPD.' : '.') : null,
            ])),
            'url' => $c->user->role === Role::Opd ? url("/layanan/{$s->code}/ajukan") : null,
        ];
    }
}
