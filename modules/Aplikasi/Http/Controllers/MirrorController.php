<?php

namespace Modules\Aplikasi\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Aplikasi\Support\Mirror;
use Modules\Aplikasi\Support\Packages;

/** Semua fitur web untuk aplikasi, dengan alamat yang sama. Hak dan paket diperiksa di Mirror dan Packages. */
class MirrorController extends Controller
{
    public function __construct(private Mirror $mirror) {}

    /** Daftar alamat yang boleh dipanggil kunci ini, untuk pembuat aplikasi. */
    public function index(Request $request)
    {
        $key = $request->attributes->get('kunci');

        return ['data' => collect($this->mirror->routes())->filter(fn ($r) => Packages::allows($key, $request->user(), $r))
            ->map(fn ($r) => ['metode' => array_values(array_diff($r->methods(), ['HEAD'])), 'alamat' => '/'.$r->uri()])->values()];
    }

    public function handle(Request $request, string $jalur)
    {
        return $this->mirror->handle($request, $jalur, $request->attributes->get('kunci'), $request->user());
    }
}
