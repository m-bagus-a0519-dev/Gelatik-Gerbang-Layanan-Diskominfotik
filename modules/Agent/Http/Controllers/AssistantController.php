<?php

namespace Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Agent\Support\Caller;
use Modules\Agent\Support\ModelChat;
use Modules\Agent\Support\ModelSettings;
use Modules\Agent\Support\Toolbox;
use RuntimeException;

/**
 * Asisten portal: mewakili pengguna yang sedang login, tanpa kunci terpisah. Tombol siap pakai memanggil alat langsung;
 * pertanyaan bebas dijawab model bila sudah diatur, atau pencarian biasa bila belum.
 */
class AssistantController extends Controller
{
    /** Alat yang hasilnya ditampilkan sebagai daftar yang bisa diketuk. */
    private const DIRECT = ['perlu_perhatian', 'cari_permohonan', 'cari_layanan'];

    public function __invoke(Request $request)
    {
        $d = $request->validate([
            'alat' => 'nullable|in:'.implode(',', self::DIRECT),
            'pesan' => 'required_without:alat|array|max:20',
            'pesan.*.role' => 'required|in:user,assistant',
            'pesan.*.content' => 'required|string|max:4000',
        ]);
        $c = new Caller($request->user());
        if ($d['alat'] ?? null) {
            [$r] = Toolbox::call($c, $d['alat'], []);

            return $this->answer($this->lead($d['alat'], $r), [['name' => $d['alat'], 'result' => $r]]);
        }
        $history = array_slice($d['pesan'], -10);
        if (! ModelSettings::configured()) {
            return $this->search($c, (string) end($history)['content']);
        }
        try {
            $out = ModelChat::run($c, $history);
        } catch (RuntimeException $e) {
            report($e);

            return $this->search($c, (string) end($history)['content'], 'Model AI sedang tidak bisa dihubungi, jadi saya carikan langsung. ');
        }

        return $this->answer($out['reply'], $out['calls']);
    }

    /** Tanpa model: kata kunci dicari di permohonan dan layanan. */
    private function search(Caller $c, string $text, string $prefix = '')
    {
        $word = mb_substr(trim($text), 0, 80);
        [$r] = Toolbox::call($c, 'cari_permohonan', ['kata' => $word, 'batas' => 5]);
        [$s] = Toolbox::call($c, 'cari_layanan', ['kata' => $word]);
        $n = count($r['permohonan'] ?? []) + count($s['layanan'] ?? []);

        return $this->answer($prefix.($n ? "Ini yang cocok dengan \"{$word}\"." : "Tidak ada yang cocok dengan \"{$word}\". Coba nomor tiket, potongan judul, nama OPD, atau nama layanan."),
            [['name' => 'cari_permohonan', 'result' => $r], ['name' => 'cari_layanan', 'result' => $s]]);
    }

    private function lead(string $tool, array $r): string
    {
        return match ($tool) {
            'perlu_perhatian' => $r['total'] || ($r['titipan_belum_ditangani']['total'] ?? 0)
                ? "{$r['total']} permohonan perlu perhatian.".(($n = $r['titipan_belum_ditangani']['total'] ?? 0) ? " Ada juga {$n} titipan berkas yang belum ditangani." : '')
                : 'Tidak ada permohonan yang bermasalah saat ini.',
            'cari_permohonan' => $r['total'] ? 'Permohonan yang terakhir bergerak.' : 'Belum ada permohonan yang bisa Anda lihat.',
            default => 'Layanan yang tersedia.',
        };
    }

    /** Teks jawaban, daftar yang bisa diketuk, dan halaman yang diminta dibuka (dipakai asisten untuk berpindah halaman). */
    private function answer(string $text, array $calls)
    {
        $cards = collect($calls)->flatMap(fn ($c) => match ($c['name']) {
            'cari_permohonan', 'perlu_perhatian' => array_map(fn ($r) => ['judul' => $r['judul'], 'sub' => "{$r['tiket']} · {$r['opd']}", 'tanda' => $r['tanda'] ?: [$r['status']], 'url' => $this->path($r['url'])], $c['result']['permohonan'] ?? []),
            'kondisi_permohonan' => [['judul' => $c['result']['judul'], 'sub' => $c['result']['tiket'], 'tanda' => $c['result']['tanda'] ?: [$c['result']['status']], 'url' => $this->path($c['result']['url'])]],
            'cari_layanan' => array_map(fn ($s) => ['judul' => $s['nama'], 'sub' => $s['kategori'] ?? 'Layanan', 'tanda' => [], 'url' => auth()->user()->opd_id ? "/layanan/{$s['kode']}/ajukan" : null], $c['result']['layanan'] ?? []),
            default => [],
        })->unique(fn ($x) => $x['url'].$x['judul'])->take(8)->values();
        $open = collect($calls)->where('name', 'buka_halaman')->pluck('result.url')->filter()->last();

        return response()->json(['teks' => $text, 'kartu' => $cards, 'buka' => $open ? $this->path($open) : null]);
    }

    private function path(string $url): string
    {
        return (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? "?{$q}" : '');
    }
}
