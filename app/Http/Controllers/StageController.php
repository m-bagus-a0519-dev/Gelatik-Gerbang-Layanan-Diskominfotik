<?php

namespace App\Http\Controllers;

use App\Http\Requests\StageOutputInput;
use App\Models\Activity;
use App\Models\RequestItem;
use App\Models\RequestStage;
use App\Models\User;
use App\Support\Access;
use App\Support\StageActionsPresenter;
use App\Workflow\Actions\CompleteStage;
use App\Workflow\Actions\DecideItem;
use App\Workflow\Actions\ResolveReview;
use App\Workflow\WorkflowEngine;
use Illuminate\Http\Request;

/**
 * Tindakan atas tahap. Setiap tindakan diteruskan ke WorkflowEngine; controller hanya memvalidasi input
 * dan memeriksa hak akses (Access::canActOnStage).
 */
class StageController extends Controller
{
    public function __construct(private WorkflowEngine $engine) {}

    public function act(Request $request, RequestStage $stage, string $action)
    {
        $u = $request->user();
        abort_unless(Access::canActOnStage($u, $stage), 403);
        Activity::$onBehalf = self::onBehalf($u, $stage);
        try {
            $msg = $this->dispatch($request, $stage, $action);
        } finally {
            Activity::$onBehalf = null;
        }

        return back()->with('success', $msg);
    }

    private function dispatch(Request $request, RequestStage $stage, string $action): string
    {
        return match ($action) {
            'verify' => $this->verify($request, $stage),
            'return' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['note' => 'required|string|max:2000', 'require_file' => 'boolean', 'fields' => 'array|max:100', 'fields.*' => 'string|max:200']);
                $this->engine->returnToOpd($stage, $d['note'], (bool) ($d['require_file'] ?? false), array_values($d['fields'] ?? []));
            }, 'Berkas dikembalikan ke OPD.'),
            'reject' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['note' => 'required|string|max:2000', 'invalid_identity' => 'boolean']);
                $this->engine->reject($stage, $d['note'], (bool) ($d['invalid_identity'] ?? false));
            }, 'Permohonan ditolak.'),
            'accept' => $this->run(fn () => $this->engine->accept($stage), 'Langkah mulai dikerjakan.'),
            'show-card' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['card_id' => 'required|integer', 'message' => 'nullable|string|max:2000']);
                $this->engine->showCard($stage, $d['card_id'], $d['message'] ?? null);
            }, 'Formulir ditampilkan ke OPD.'),
            'message' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['message' => 'required|string|max:4000', 'needs_reply' => 'boolean']);
                $this->engine->messageOpd($stage, $d['message'], (bool) ($d['needs_reply'] ?? false));
            }, 'Pesan terkirim ke OPD.'),
            'complete' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['note' => 'nullable|string|max:4000', 'info_status' => 'nullable|in:'.implode(',', CompleteStage::INFO_STATUSES), 'info_message' => 'nullable|string|max:4000'] + StageOutputInput::rules());
                $this->engine->complete($stage, $d['note'] ?? null, $d['info_status'] ?? 'berhasil', $d['info_message'] ?? null, StageOutputInput::given($request));
            }, 'Langkah selesai dan diserahterimakan.'),
            'send-back' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['target' => 'required|string', 'note' => 'required|string|max:2000', 'fields' => 'array|max:100', 'fields.*' => 'string|max:200']);
                $d['target'] === StageActionsPresenter::OPD ? $this->engine->messageOpd($stage, $d['note'], true, array_values($d['fields'] ?? [])) : $this->engine->sendBack($stage, $d['target'], $d['note'], array_values($d['fields'] ?? []));
            }, 'Dikembalikan. Anda diberi tahu setelah dijawab.'),
            'resolve-review' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['decision' => 'required|in:'.implode(',', array_keys(ResolveReview::DECISIONS)), 'note' => 'required|string|max:2000'] + StageOutputInput::rules());
                $this->engine->resolveReview($stage, $d['decision'], $d['note'], StageOutputInput::given($request));
            }, 'Tinjauan ulang dijawab.'),
            'dismiss-notice' => $this->run(fn () => $this->engine->dismissNotice($stage), 'Pekerjaan dilanjutkan.'),
            'reassign' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['user_id' => 'required|integer']);
                $this->engine->reassign($stage, User::findOrFail($d['user_id']));
            }, 'Penanggung jawab langkah dialihkan.'),
            'consolidate' => $this->run(function () use ($request, $stage) {
                $d = $request->validate(['title' => 'required|string|max:200', 'file' => 'nullable|file|mimes:pdf|max:'.config('portal.max_upload_kb'), 'link' => 'nullable|url', 'note' => 'nullable|string|max:4000']);
                $this->engine->consolidate($stage, $d['title'], $request->file('file'), $d['link'] ?? null, $d['note'] ?? null);
            }, 'Hasil akhir terkirim ke OPD.'),
            default => abort(404),
        };
    }

    /** Keterangan bila superadmin mengerjakan tahap tim yang bukan timnya; null bila ia anggota tim itu sendiri. */
    public static function onBehalf(User $u, RequestStage $stage): ?string
    {
        if (! $u->isSuperadmin()) {
            return null;
        }
        $own = in_array($stage->type, ['verification', 'consolidation'], true) ? $u->isVerifier() : in_array($stage->team_id, $u->workTeamIds(), true);

        return $own ? null : "oleh superadmin {$u->name} untuk {$stage->team->name}";
    }

    private function verify(Request $request, RequestStage $stage): string
    {
        $d = $request->validate(['selected' => 'array', 'selected.*' => 'string', 'note' => 'nullable|string|max:2000']);
        $this->engine->verify($stage, $d['selected'] ?? [], $d['note'] ?? null);

        return 'Berkas lengkap, permohonan diteruskan ke tim.';
    }

    private function run(callable $fn, string $msg): string
    {
        $fn();

        return $msg;
    }

    public function decideItem(Request $request, RequestItem $item)
    {
        $stage = RequestStage::where('service_request_id', $item->service_request_id)->where('stage_key', $item->stage_key)->firstOrFail();
        abort_unless(Access::canActOnStage($request->user(), $stage), 403);
        $d = $request->validate(['decision' => 'required|in:'.implode(',', array_keys(DecideItem::DECISIONS)), 'note' => 'nullable|string|max:1000']);
        Activity::$onBehalf = self::onBehalf($request->user(), $stage);
        try {
            $this->engine->decideItem($item, $stage, $d['decision'], $d['note'] ?? null);
        } finally {
            Activity::$onBehalf = null;
        }

        return back()->with('success', 'Keputusan item disimpan.');
    }
}
