<?php

namespace Modules\Ai\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Service;
use App\Models\ServiceVersion;
use Modules\Ai\Support\AiGuide;

/** Unduhan panduan AI dinamis dari modul Ai (hanya struktur; hak akses lewat middleware inti kewenangan:layanan.kelola). */
class AiGuideController extends Controller
{
    public function index()
    {
        return $this->download(null, null);
    }

    public function forVersion(Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id, 404);

        return $this->download($service, $version);
    }

    private function download(?Service $service, ?ServiceVersion $version)
    {
        $md = AiGuide::markdown($service, $version);
        Activity::log(null, 'ai_guide', 'Panduan AI penyusun diunduh'.($service ? " untuk {$service->name} v{$version->number}" : '').'.', true);

        return response()->streamDownload(fn () => print ($md), AiGuide::filename($service, $version), ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
