<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\DocumentTemplate;
use App\Models\Result;
use App\Models\ServiceRequest;
use App\Models\StageOutput;
use App\Support\Access;
use App\Workflow\ServiceCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Unduhan berkas selalu lewat pemeriksaan hak akses; berkas disimpan di luar web root. */
class FileController extends Controller
{
    public function attachment(Request $request, Attachment $attachment)
    {
        $r = ServiceRequest::findOrFail($attachment->service_request_id);
        abort_unless(Access::canView($request->user(), $r), 403);
        // Aturan rahasia sama dengan yang tampil di halaman (CardPresenter); tautan yang disalin tidak melewatinya.
        $comp = collect($attachment->card?->components)->firstWhere('key', $attachment->component_key);
        abort_if(! empty($comp['secret']) && ! ServiceCards::canSeeSecret($request->user(), $comp, $r), 403);

        return $this->download($attachment->path, $attachment->original_name);
    }

    public function result(Request $request, Result $result)
    {
        abort_unless(Access::canView($request->user(), ServiceRequest::findOrFail($result->service_request_id)) && $result->path, 403);

        return $this->download($result->path, $result->original_name);
    }

    /** Keluaran tim: internal yang boleh melihat permohonan; OPD hanya lampiran resmi yang sudah ikut hasil resmi. */
    public function output(Request $request, StageOutput $output)
    {
        $r = ServiceRequest::findOrFail($output->service_request_id);
        abort_unless(Access::canView($request->user(), $r) && $output->path, 403);
        abort_if($request->user()->role === Role::Opd && ! ($output->official && $output->result_id), 403);

        return $this->download($output->path, $output->original_name);
    }

    public function template(DocumentTemplate $template)
    {
        abort_unless($template->path, 404);

        return $this->download($template->path, $template->original_name);
    }

    private function download(string $path, string $name)
    {
        abort_unless(Storage::exists($path), 404, 'Berkas tidak ditemukan.');

        return Storage::download($path, $name);
    }
}
