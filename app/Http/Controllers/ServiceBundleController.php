<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Models\Activity;
use App\Support\Bundle\ServiceBundle;
use App\Support\Bundle\ServiceBundleImport;
use Illuminate\Http\Request;

/** Ekspor dan impor susunan layanan antar portal (docs/27). */
class ServiceBundleController extends Controller
{
    public function export(Request $request)
    {
        $d = $request->validate(['layanan' => 'nullable|array', 'layanan.*' => 'integer']);
        $path = ServiceBundle::build($d['layanan'] ?? null);
        Activity::log(null, 'services_exported', empty($d['layanan']) ? 'Susunan semua layanan diekspor.' : 'Susunan '.count($d['layanan']).' layanan diekspor.', true);

        return response()->download($path, 'layanan-gelatik-'.now('Asia/Jakarta')->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function preview(Request $request)
    {
        return response()->json($this->open($request)->preview());
    }

    public function import(Request $request)
    {
        $d = $request->validate(['services' => 'array', 'services.*' => 'string|max:40', 'update_tasks' => 'boolean']);
        $r = $this->open($request)->run($d['services'] ?? [], (bool) ($d['update_tasks'] ?? false));
        $n = count($r['services']);
        $problems = count(array_filter($r['services'], fn ($s) => $s['issues']));

        return back()->with('success', "{$n} layanan masuk sebagai draf".($problems ? "; {$problems} di antaranya perlu dilengkapi sebelum terbit." : '. Periksa, lalu terbitkan.')
            .($r['teams'] ? " {$r['teams']} tim baru dibuat, jangan lupa tambahkan anggotanya." : ''));
    }

    /** Berkas ini juga membuat tim dan tugas tim, jadi pengimpor harus memegang ketiga kewenangannya. */
    private function open(Request $request): ServiceBundleImport
    {
        $u = $request->user();
        abort_unless($u->hasCapability(Capability::Teams) && $u->hasCapability(Capability::TeamTasks), 403, 'Impor layanan butuh kewenangan mengelola tim dan tugas tim.');
        $request->validate(['file' => 'required|file|extensions:zip|max:'.config('portal.max_upload_kb')], ['file.extensions' => 'Pilih berkas .zip hasil ekspor layanan.']);

        return ServiceBundleImport::open($request->file('file')->getRealPath());
    }
}
