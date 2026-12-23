<?php

namespace App\Http\Controllers;

use App\Models\Result;
use App\Models\ServiceRequest;
use App\Support\Access;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;

/** Tindakan Tim Verifikasi di luar tahap: terbitkan ulang hasil resmi, tutup titik tunggu "tidak dilanjutkan". */
class ResultController extends Controller
{
    public function __construct(private WorkflowEngine $engine) {}

    public function reissue(Request $request, Result $result)
    {
        $u = $request->user();
        abort_unless(($u->isSuperadmin() || $u->isVerifier()) && Access::canView($u, ServiceRequest::findOrFail($result->service_request_id)), 403);
        $d = $request->validate(['title' => 'required|string|max:200', 'file' => 'nullable|file|mimes:pdf|max:'.config('portal.max_upload_kb'),
            'link' => 'nullable|url:http,https|max:2000', 'reason' => 'required|string|max:1000']);
        $this->engine->reissueResult($result, $d['title'], $request->file('file'), $d['link'] ?? null, $d['reason']);

        return back()->with('success', 'Hasil resmi diterbitkan ulang. OPD sudah diberi tahu.');
    }

    public function closeWait(Request $request, ServiceRequest $serviceRequest)
    {
        $u = $request->user();
        abort_unless($u->isSuperadmin() || $u->isVerifier(), 403);
        $d = $request->validate(['reason' => 'required|string|max:1000']);
        $this->engine->closeNotContinued($serviceRequest, $d['reason']);

        return back()->with('success', 'Permohonan ditutup: tidak dilanjutkan.');
    }
}
