<?php

namespace App\Http\Controllers;

use App\Models\RequestLink;
use App\Models\StageOutput;
use App\Support\Branding;
use App\Support\PublicStatus;
use App\Support\RequestLinks;
use Illuminate\Support\Facades\Storage;

/**
 * Halaman status dan hasil untuk pemohon tanpa akun. Mengunduh memakai POST supaya pratinjau tautan otomatis di
 * aplikasi chat tidak ikut mengunduh. Tidak ada login: siapa pun yang memegang tautan bisa membukanya (docs/20 §6).
 */
class PublicStatusController extends Controller
{
    private const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private'];

    public function show(string $token)
    {
        $link = RequestLinks::find($token);

        return response()->view('public.status', [
            'd' => $link ? PublicStatus::data($link->request) : null, 'token' => $token, 'brand' => Branding::data(),
        ], $link ? 200 : 404, self::HEADERS);
    }

    public function result(string $token, int $id)
    {
        $x = PublicStatus::results($this->link($token)->request)->firstWhere('id', $id);
        abort_unless($x?->path && Storage::exists($x->path), 404);

        return Storage::download($x->path, $x->original_name, self::HEADERS);
    }

    /** Lampiran teknis resmi yang ikut hasil terbaru. */
    public function attachment(string $token, int $id)
    {
        $r = $this->link($token)->request;
        $o = StageOutput::where('service_request_id', $r->id)->where('official', true)
            ->whereIn('result_id', PublicStatus::results($r)->pluck('id'))->find($id);
        abort_unless($o?->path && Storage::exists($o->path), 404);

        return Storage::download($o->path, $o->original_name, self::HEADERS);
    }

    private function link(string $token): RequestLink
    {
        return RequestLinks::find($token) ?? abort(404);
    }
}
