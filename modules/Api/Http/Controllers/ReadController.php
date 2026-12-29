<?php

namespace Modules\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Integration\RequestContent;
use App\Models\ApiKey;
use App\Models\Attachment;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Tingkat 4–6: membaca semua permohonan di layanan "sampai selesai" yang dibuka untuk kunci ini. */
class ReadController extends Controller
{
    public function index(Request $request)
    {
        $d = $request->validate(['status' => 'nullable|string|max:30', 'layanan' => 'nullable|string|max:60', 'sejak' => 'nullable|date', 'per_halaman' => 'nullable|integer|between:1,100']);
        $page = $this->key($request)->readableRequests()->with(RequestContent::WITH)
            ->when($d['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($d['layanan'] ?? null, fn ($q, $s) => $q->whereHas('service', fn ($w) => $w->where('code', $s)))
            ->when($d['sejak'] ?? null, fn ($q, $s) => $q->where('updated_at', '>=', $s))
            ->latest('id')->paginate($d['per_halaman'] ?? 25, ['*'], 'halaman')->withQueryString();

        return ['data' => $page->getCollection()->map(RequestContent::summary(...)), 'halaman' => $page->currentPage(), 'halaman_terakhir' => $page->lastPage(), 'total' => $page->total()];
    }

    public function show(Request $request, int $id)
    {
        return ['data' => RequestContent::detail($this->find($request, $id), $this->key($request)->level)];
    }

    public function attachment(Request $request, int $id, int $berkas)
    {
        $a = Attachment::where('service_request_id', $this->find($request, $id)->id)->find($berkas);

        return $this->download($a?->path, $a?->original_name);
    }

    public function results(Request $request, int $id)
    {
        return ['data' => RequestContent::results($this->find($request, $id), 6)];
    }

    public function resultFile(Request $request, int $id, int $hasil)
    {
        $x = $this->find($request, $id)->results()->whereNull('replaced_by')->find($hasil);

        return $this->download($x?->path, $x?->original_name);
    }

    /** Lampiran resmi tim yang sudah ikut hasil yang berlaku; kiriman internal lain tidak bisa diunduh. */
    public function resultAttachment(Request $request, int $id, int $hasil, int $lampiran)
    {
        $r = $this->find($request, $id);
        $x = $r->results()->whereNull('replaced_by')->find($hasil);
        $o = $x ? $r->outputs()->where('official', true)->where('result_id', $x->id)->find($lampiran) : null;

        return $this->download($o?->path, $o?->original_name);
    }

    private function key(Request $request): ApiKey
    {
        return $request->attributes->get('kunci');
    }

    private function find(Request $request, int $id): ServiceRequest
    {
        $r = $this->key($request)->readableRequests()->find($id) ?? abort(404, 'Permohonan tidak ditemukan atau di luar layanan yang dibuka untuk kunci ini.');
        $request->attributes->set('permohonan', $r->id);

        return $r;
    }

    private function download(?string $path, ?string $name)
    {
        abort_unless($path && Storage::exists($path), 404, 'Berkas tidak ditemukan.');

        return Storage::download($path, $name);
    }
}
