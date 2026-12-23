<?php

namespace Modules\Agent\Tools;

use App\Models\Service;
use Modules\Agent\Support\Caller;

/** cari_layanan: daftar layanan aktif menurut kata kunci. */
class SearchServices extends Tool
{
    public function name(): string
    {
        return 'cari_layanan';
    }

    public function description(): string
    {
        return 'Cari layanan yang tersedia di portal menurut nama, kategori, atau penjelasannya. Kosongkan kata untuk semua layanan.';
    }

    public function properties(): array
    {
        return ['kata' => ['type' => 'string', 'description' => 'Kata kunci, mis. subdomain']];
    }

    public function run(Caller $c, array $args): array
    {
        $w = self::text($args, 'kata');

        return ['layanan' => Service::where('is_active', true)->whereNotNull('active_version_id')
            ->when($w !== '', fn ($q) => $q->where(fn ($x) => $x->where('name', 'like', self::like($w))->orWhere('category', 'like', self::like($w))->orWhere('description', 'like', self::like($w))))
            ->orderBy('name')->limit(50)->get()
            ->map(fn (Service $s) => ['kode' => $s->code, 'nama' => $s->name, 'kategori' => $s->category, 'penjelasan' => $s->description, 'perkiraan' => $s->estimate_label])->all()];
    }
}
