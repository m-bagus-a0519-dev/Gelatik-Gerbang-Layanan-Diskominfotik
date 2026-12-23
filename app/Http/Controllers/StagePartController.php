<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\RequestStage;
use App\Support\Access;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;

/**
 * Bagian sub-tim, penunjukan orang, dan simpan draf pada tahap tim. Tipis: validasi, hak akses, lalu WorkflowEngine.
 * Menyelesaikan bagian dan menyimpan draf untuk yang berhak mengerjakan tahap; menunjuk dan melewati untuk koordinator.
 */
class StagePartController extends Controller
{
    public function __construct(private WorkflowEngine $engine) {}

    public function complete(Request $request, RequestStage $stage, string $part)
    {
        abort_unless(Access::canActOnStage($request->user(), $stage), 403);
        $d = $request->validate(['note' => 'nullable|string|max:4000', 'outputs' => 'array', 'outputs.*' => 'file|max:'.config('portal.max_upload_kb'),
            'output_links' => 'array', 'output_links.*' => 'nullable|url:http,https|max:2000']);
        $given = array_filter($request->file('outputs', []) + ($d['output_links'] ?? []));

        return $this->as($request, $stage, fn () => $this->engine->completePart($stage, $part, $given, $d['note'] ?? null), 'Bagian diselesaikan.');
    }

    public function skip(Request $request, RequestStage $stage, string $part)
    {
        abort_unless(Access::canCoordinateStage($request->user(), $stage), 403);
        $d = $request->validate(['reason' => 'required|string|max:2000']);

        return $this->as($request, $stage, fn () => $this->engine->skipPart($stage, $part, $d['reason']), 'Bagian dilewati.');
    }

    /** Koordinator melewati langkah opsional (docs/09 poin 3), wajib beralasan. */
    public function skipStage(Request $request, RequestStage $stage)
    {
        abort_unless(Access::canCoordinateStage($request->user(), $stage), 403);
        $d = $request->validate(['reason' => 'required|string|max:2000']);

        return $this->as($request, $stage, fn () => $this->engine->skipStage($stage, $d['reason']), 'Langkah opsional dilewati.');
    }

    /** Tanpa kunci bagian = penunjukan untuk seluruh tugas. Daftar kosong menghapus penunjukan. */
    public function designate(Request $request, RequestStage $stage)
    {
        abort_unless(Access::canCoordinateStage($request->user(), $stage), 403);
        $d = $request->validate(['part' => 'nullable|string|max:60', 'user_ids' => 'array', 'user_ids.*' => 'integer']);

        return $this->as($request, $stage, fn () => $this->engine->designate($stage, $d['part'] ?? null, $d['user_ids'] ?? []), 'Penunjukan disimpan.');
    }

    public function draft(Request $request, RequestStage $stage)
    {
        abort_unless(Access::canActOnStage($request->user(), $stage), 403);
        $d = $request->validate(['part' => 'nullable|string|max:60', 'note' => 'nullable|string|max:4000', 'info_status' => 'nullable|in:berhasil,perubahan,masalah',
            'info_message' => 'nullable|string|max:4000', 'links' => 'array', 'links.*' => 'nullable|url:http,https|max:2000']);

        return $this->as($request, $stage, fn () => $this->engine->saveDraft($stage, $d['part'] ?? null, $d), 'Draf disimpan.');
    }

    private function as(Request $request, RequestStage $stage, callable $fn, string $msg)
    {
        Activity::$onBehalf = StageController::onBehalf($request->user(), $stage);
        try {
            $fn();
        } finally {
            Activity::$onBehalf = null;
        }

        return back()->with('success', $msg);
    }
}
