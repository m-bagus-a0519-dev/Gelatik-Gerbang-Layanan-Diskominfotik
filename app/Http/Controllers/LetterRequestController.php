<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitLetterRequest;
use App\Models\Opd;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\Access;
use App\Support\ApplyFormPresenter;
use App\Support\OnBehalf;
use App\Support\RequestLinks;
use App\Workflow\TicketNumber;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** Tim Verifikasi dan admin website mengajukan atas nama OPD dari surat resmi (docs/20 §2). */
class LetterRequestController extends Controller
{
    /** Pilih layanan dan OPD dulu, karena isi formulir dan daftar katalog bergantung pada keduanya. */
    public function choose(Request $request)
    {
        abort_unless(OnBehalf::canEnter($request->user()), 403);

        return Inertia::render('Requests/LetterChoose', [
            'services' => OnBehalf::services()->orderBy('name')->get(['id', 'code', 'name']),
            'opds' => Opd::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function form(Request $request, Service $service, Opd $opd)
    {
        abort_unless(OnBehalf::canEnter($request->user()), 403);
        abort_if((bool) $service->closedMessage(), 404, (string) $service->closedMessage());
        abort_unless($service->allow_letter, 404);

        return Inertia::render('Requests/LetterForm', ApplyFormPresenter::form($service, null, $opd) + ['opd' => $opd->only(['id', 'name'])]);
    }

    public function store(SubmitLetterRequest $request, Service $service, Opd $opd, WorkflowEngine $engine)
    {
        $l = $request->validated('letter');
        $r = TicketNumber::transaction(function () use ($request, $service, $opd, $engine, $l) {
            $file = $request->file('letter.file');
            $r = ServiceRequest::create([
                'service_id' => $service->id, 'service_version_id' => $service->active_version_id, 'opd_id' => $opd->id, 'user_id' => null,
                'title' => $request->input('title'), 'channel' => 'letter', 'entered_by' => $request->user()->id,
                'contact_name' => $l['contact_name'], 'contact_email' => $l['contact_email'] ?? null, 'contact_phone' => $l['contact_phone'] ?? null,
                'letter_number' => $l['number'], 'letter_date' => $l['date'], 'signatory' => $l['signatory'] ?? null, 'letter_name' => $file->getClientOriginalName(),
            ]);
            $r->update(['letter_path' => $file->store("permohonan/{$r->id}/surat")]);
            $engine->submit($r, $request->input('items', []), $request->input('cards', []), $request->file('files', []));
            RequestLinks::issue($r);

            return $r->fresh();
        });

        return redirect("/permohonan/{$r->id}")->with('success', "Permohonan {$r->ticket_no} dibuat. Salin tautan status untuk pemohon di bagian Surat resmi.");
    }

    public function scan(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless(Access::canView($request->user(), $serviceRequest) && $serviceRequest->letter_path, 403);
        abort_unless(Storage::exists($serviceRequest->letter_path), 404, 'Berkas tidak ditemukan.');

        return Storage::download($serviceRequest->letter_path, $serviceRequest->letter_name);
    }
}
