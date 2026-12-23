<?php

namespace Modules\Agent\Tools;

use App\Support\Access;
use Modules\Agent\Support\Caller;

/** buka_halaman: tautan halaman portal yang memang ada di menu akun itu, atau halaman satu permohonan. */
class OpenPage extends Tool
{
    public function name(): string
    {
        return 'buka_halaman';
    }

    public function description(): string
    {
        return 'Beri tautan halaman portal: isi tiket untuk halaman permohonan, atau halaman untuk menu yang tersedia bagi akun ini. Kosongkan keduanya untuk melihat daftar halaman.';
    }

    public function properties(): array
    {
        return [
            'tiket' => ['type' => 'string', 'description' => 'Nomor tiket permohonan'],
            'halaman' => ['type' => 'string', 'description' => 'Kunci atau nama menu, mis. permohonan'],
        ];
    }

    public function run(Caller $c, array $args): array
    {
        if (self::text($args, 'tiket') !== '') {
            $r = RequestCondition::find($c, $args);

            return ['judul' => $r->ticket_no, 'url' => url("/permohonan/{$r->id}")];
        }
        $pages = collect(Access::nav($c->user))->map(fn ($n) => ['halaman' => $n['key'], 'judul' => $n['label'], 'url' => url($n['href'])]);
        $want = mb_strtolower(self::text($args, 'halaman'));
        if ($want === '') {
            return ['halaman_tersedia' => $pages->all()];
        }
        $hit = $pages->first(fn ($p) => $p['halaman'] === $want) ?? $pages->first(fn ($p) => str_contains(mb_strtolower($p['judul']), $want));

        return $hit ?? throw new ToolError('Halaman itu tidak tersedia untuk akun ini. Yang tersedia: '.$pages->pluck('halaman')->implode(', ').'.');
    }
}
