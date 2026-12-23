<?php

namespace App\Http\Controllers;

use App\Models\CardInstance;
use App\Models\ServiceRequest;
use App\Support\Access;
use App\Support\OnBehalf;
use App\Support\OpeningItems;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;

/** OPD, atau Tim Verifikasi yang mewakilinya, merespons kartu; diteruskan ke WorkflowEngine::respondCard. */
class CardController extends Controller
{
    public function respond(Request $request, CardInstance $card, WorkflowEngine $engine)
    {
        $r = ServiceRequest::findOrFail($card->service_request_id);
        abort_unless(Access::isOpdOf($request->user(), $r) || OnBehalf::represents($request->user(), $r), 403);
        $request->validate(['values' => 'array', 'files' => 'array', 'files.*' => 'file|max:'.config('portal.max_upload_kb'),
            'items' => 'array', 'items.*.package_item_id' => 'required|integer', 'items.*.stage_key' => 'required|string', 'items.*.data' => 'array']);
        $items = $card->purpose === 'opening' ? $request->input('items', []) : [];
        if ($items) {
            OpeningItems::validate($r, $card, $items);
        }
        $engine->respondCard($card, $request->input('values', []), $request->file('files', []), $request->user(), $items);

        return back()->with('success', $card->purpose === 'opening' ? 'Permohonan dilanjutkan.' : 'Formulir terkirim.');
    }

    /** Tim pemilik tahap (atau superadmin) menutup kartu yang tidak lagi ditunggu jawabannya. */
    public function close(Request $request, CardInstance $card, WorkflowEngine $engine)
    {
        abort_unless($card->stage && Access::canActOnStage($request->user(), $card->stage), 403);
        $d = $request->validate(['reason' => 'required|string|max:500']);
        $engine->closeCard($card, $d['reason'], $request->user());

        return back()->with('success', 'Formulir ditutup. OPD sudah diberi tahu.');
    }
}
