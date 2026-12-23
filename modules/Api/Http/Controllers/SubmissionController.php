<?php

namespace Modules\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\CardInstance;
use App\Models\Intake;
use App\Models\ServiceRequest;
use App\Support\OpeningItems;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Api\Http\Requests\BotSubmission;
use Modules\Api\Support\BotReply;
use Modules\Api\Support\Submissions;

/** Tingkat 2–3: bot mengirim permohonan atau titipan, memantau kirimannya sendiri, dan meneruskan jawaban pemohon. */
class SubmissionController extends Controller
{
    public function store(BotSubmission $request)
    {
        [$row, $new] = Submissions::store($request);
        if ($row instanceof ServiceRequest) {
            $request->attributes->set('permohonan', $row->id);
        }

        return response()->json(['data' => $this->reply($row)], $new ? 201 : 200);
    }

    public function show(Request $request, string $tiket)
    {
        return ['data' => $this->reply($this->find($request, $tiket))];
    }

    public function answer(Request $request, string $tiket, WorkflowEngine $engine)
    {
        $r = $this->find($request, $tiket);
        abort_unless($r instanceof ServiceRequest && $r->user_id === null, 422, 'Permintaan data untuk pemohon berakun dijawab lewat portal, bukan lewat bot.');
        $d = $request->validate(['kartu_id' => 'required|integer', 'isian' => 'array', 'berkas' => 'array', 'berkas.*' => 'file|max:'.config('portal.max_upload_kb'),
            'kebutuhan' => 'array', 'kebutuhan.*.item_id' => 'required|integer', 'kebutuhan.*.langkah' => 'required|string', 'kebutuhan.*.isian' => 'array']);
        $card = CardInstance::where('service_request_id', $r->id)->where('kind', 'request')->find($d['kartu_id']) ?? abort(404, 'Kartu tidak ditemukan.');
        $items = $card->purpose === 'opening' ? Submissions::items($d['kebutuhan'] ?? []) : [];
        try {
            if ($items) {
                OpeningItems::validate($r, $card, $items);
            }
            $engine->respondCard($card, $request->input('isian', []), $request->file('berkas', []), null, $items);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(Submissions::rename($e->errors()));
        }

        return ['data' => $this->reply($r->fresh())];
    }

    /** Hanya kiriman kunci ini dengan kontak chat yang sama; selain itu 404, supaya data antarpemohon tidak tertukar. */
    private function find(Request $request, string $ticket): ServiceRequest|Intake
    {
        $ref = (string) $request->input('contact_ref');
        if ($ref === '') {
            throw ValidationException::withMessages(['contact_ref' => 'contact_ref wajib diisi.']);
        }
        /** @var ApiKey $key */
        $key = $request->attributes->get('kunci');
        $i = Intake::where('api_key_id', $key->id)->where('ticket_no', $ticket)->where('contact_ref', $ref)->first();
        $r = $i?->service_request_id ? $i->request : ServiceRequest::where('api_key_id', $key->id)->where('ticket_no', $ticket)->where('contact_ref', $ref)->first();
        if ($r) {
            $request->attributes->set('permohonan', $r->id);
        }

        return $r ?? $i ?? abort(404, 'Kiriman tidak ditemukan.');
    }

    private function reply(ServiceRequest|Intake $row): array
    {
        return $row instanceof Intake ? BotReply::intake($row) : BotReply::request($row);
    }
}
