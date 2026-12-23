<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Inquiry;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\Access;
use App\Workflow\Notifier;
use Illuminate\Http\Request;

/** Pertanyaan/teguran pimpinan ke tim atas satu permohonan. */
class InquiryController extends Controller
{
    public function store(Request $request, ServiceRequest $serviceRequest)
    {
        $u = $request->user();
        abort_unless(Access::canInquire($u, $serviceRequest) && Access::canView($u, $serviceRequest), 403);
        $d = $request->validate(['kind' => 'required|in:pertanyaan,teguran', 'message' => 'required|string|max:2000', 'team_id' => 'nullable|exists:teams,id']);
        $teamId = ! empty($d['team_id']) ? (int) $d['team_id'] : Team::verification()->id;
        abort_unless(Access::canInquire($u, $teamId), 403);
        $q = Inquiry::create($d + ['service_request_id' => $serviceRequest->id, 'from_user_id' => $u->id]);
        Notifier::team($teamId, $serviceRequest, $d['kind'] === 'teguran' ? 'Teguran pimpinan' : 'Pertanyaan pimpinan', $d['message'], $d['kind'] === 'teguran' ? 'danger' : 'warning', important: true);
        Activity::log($serviceRequest, 'inquiry', "{$u->name} mengirim {$d['kind']}: {$d['message']}", true);

        return back()->with('success', ucfirst($d['kind']).' terkirim.');
    }

    public function answer(Request $request, Inquiry $inquiry)
    {
        $u = $request->user();
        $allowed = $u->isSuperadmin() || ($inquiry->team_id && in_array($inquiry->team_id, $u->teamScopeIds(), true))
            || (! $inquiry->team_id && $u->isVerifier());
        abort_unless($allowed && ! $inquiry->answer, 403);
        $d = $request->validate(['answer' => 'required|string|max:2000']);
        $inquiry->update(['answer' => $d['answer'], 'answered_by' => $u->id, 'answered_at' => now()]);
        Notifier::users(User::whereKey($inquiry->from_user_id)->get(), $inquiry->request, 'Jawaban '.$inquiry->kind, $d['answer']);
        Activity::log($inquiry->request, 'inquiry_answered', "{$u->name} menjawab {$inquiry->kind}: {$d['answer']}", true);

        return back()->with('success', 'Jawaban terkirim.');
    }
}
