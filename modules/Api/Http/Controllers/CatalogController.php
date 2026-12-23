<?php

namespace Modules\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Models\Opd;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Api\Support\BotForm;

/** Tingkat 1: layanan yang dibuka untuk bot, formulirnya, templat dokumen, dan daftar OPD. */
class CatalogController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => $request->attributes->get('kunci')->services()->orderBy('name')->get()->map(BotForm::service(...))];
    }

    public function show(Request $request, string $kode)
    {
        return ['data' => BotForm::detail($this->service($request, $kode), Opd::find((int) $request->query('opd_id')))];
    }

    /** Hanya templat yang dipakai formulir layanan itu. */
    public function template(Request $request, string $kode, int $id)
    {
        $s = $this->service($request, $kode);
        $used = collect(BotForm::detail($s, null)['kartu'])->flatMap(fn ($c) => $c['isian'])->pluck('templat.url')->filter()->contains(fn ($u) => str_ends_with($u, "/templat/{$id}"));
        $t = $used ? DocumentTemplate::find($id) : null;
        abort_unless($t?->path && Storage::exists($t->path), 404, 'Templat tidak ditemukan.');

        return Storage::download($t->path, $t->original_name);
    }

    public function opds()
    {
        return ['data' => Opd::orderBy('name')->get()->map(fn (Opd $o) => ['id' => $o->id, 'nama' => $o->name, 'singkatan' => $o->short])];
    }

    private function service(Request $request, string $kode)
    {
        return $request->attributes->get('kunci')->services()->where('code', $kode)->first() ?? abort(404, 'Layanan tidak ditemukan atau tidak dibuka untuk bot.');
    }
}
