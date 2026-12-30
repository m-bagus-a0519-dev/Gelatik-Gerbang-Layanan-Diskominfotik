<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Integration\Intakes;
use App\Models\Activity;
use App\Models\Intake;
use App\Models\User;
use App\Support\ApplyFormPresenter;
use App\Support\OnBehalf;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Titipan berkas dari bot: Tim Verifikasi menghubungi pemohon, menautkan titipan ke akunnya, atau menutupnya (docs/20 §5). */
class IntakeController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(OnBehalf::handlesIntakes($request->user()), 403);
        $tab = $request->input('tab') === 'selesai' ? 'selesai' : 'buka';
        $q = Intake::with(['service', 'opd', 'key', 'user', 'request'])->latest('id');
        $tab === 'buka' ? $q->whereIn('status', Intake::OPEN) : $q->whereNotIn('status', Intake::OPEN);
        $page = $q->paginate(20)->withQueryString();
        // Titipan yang dibuka dari notifikasi atau asisten bisa ada di tab lain.
        $picked = Intake::with(['service', 'opd', 'key', 'user', 'request'])->find((int) $request->input('id')) ?? $page->first();

        return Inertia::render('Intakes/Index', [
            'intakes' => $page->through(fn (Intake $i) => $this->row($i)),
            'picked' => $picked ? $this->detail($picked) : null,
            'tab' => $tab,
            'openCount' => Intake::whereIn('status', Intake::OPEN)->count(),
        ]);
    }

    public function update(Request $request, Intake $intake)
    {
        abort_unless(OnBehalf::handlesIntakes($request->user()), 403);
        $d = $request->validate(['status' => 'required|in:dihubungi,ditutup,baru', 'reason' => 'required_if:status,ditutup|nullable|string|max:500']);
        $this->guardOpen($intake, $d['status'] === 'baru');
        $intake->update(['status' => $d['status'], 'handled_by' => $request->user()->id,
            'close_reason' => $d['status'] === 'ditutup' ? $d['reason'] : null,
            'contacted_at' => $d['status'] === 'dihubungi' ? now() : $intake->contacted_at]);
        Activity::log(null, 'intake_status', "Titipan {$intake->ticket_no}: ".Intake::STATUS[$d['status']].'.', true);

        return back()->with('success', 'Titipan ditandai: '.lcfirst(Intake::STATUS[$d['status']]).'.');
    }

    public function link(Request $request, Intake $intake)
    {
        abort_unless(OnBehalf::handlesIntakes($request->user()), 403);
        $this->guardOpen($intake);
        $u = User::where('role', Role::Opd->value)->where('is_active', true)->find((int) $request->validate(['user_id' => 'required|integer'])['user_id']);
        if (! $u) {
            throw ValidationException::withMessages(['user_id' => 'Pilih akun OPD yang aktif.']);
        }
        Intakes::link($intake, $u, $request->user());

        return back()->with('success', "Titipan ditautkan ke {$u->name}. Ia tinggal memeriksa dan mengirim formulirnya.");
    }

    public function file(Request $request, Intake $intake, int $index)
    {
        abort_unless(OnBehalf::handlesIntakes($request->user()), 403);
        $f = ($intake->files ?? [])[$index] ?? abort(404);
        abort_unless(Storage::exists($f['path']), 404, 'Berkas tidak ditemukan.');

        return Storage::download($f['path'], $f['name']);
    }

    private function guardOpen(Intake $i, bool $reopen = false): void
    {
        if ($reopen ? $i->status !== 'ditutup' : ! in_array($i->status, Intake::OPEN, true)) {
            throw ValidationException::withMessages(['status' => 'Titipan ini sudah '.lcfirst(Intake::STATUS[$i->status]).'.']);
        }
    }

    private function row(Intake $i): array
    {
        return ['id' => $i->id, 'ticket' => $i->ticket_no, 'name' => $i->name, 'service' => $i->service->name.($i->service->trashed() ? ' (terhapus)' : ''), 'opd' => $i->opd->name,
            'status' => $i->status, 'status_label' => Intake::STATUS[$i->status], 'created_at' => $i->created_at->toIso8601String(),
            'late' => in_array($i->status, Intake::OPEN, true) && $i->created_at->lt(now()->subDays(30))];
    }

    private function detail(Intake $i): array
    {
        return $this->row($i) + [
            'via' => $i->key?->name, 'email' => $i->email, 'phone' => $i->phone, 'title' => $i->title, 'close_reason' => $i->close_reason,
            'service_closed' => $i->service_request_id ? null : $i->service->closedMessage(),
            'answers' => $this->answers($i),
            'files' => collect($i->files ?? [])->map(fn ($f, $n) => ['name' => $f['name'], 'size' => $f['size'], 'url' => "/titipan/{$i->id}/berkas/{$n}"])->values(),
            'account' => $i->user ? ['name' => $i->user->name, 'email' => $i->user->email] : null,
            'request' => $i->request ? ['id' => $i->request->id, 'ticket' => $i->request->ticket_no] : null,
            'candidates' => in_array($i->status, Intake::OPEN, true) ? Intakes::candidates($i) : [],
        ];
    }

    /** Isian titipan dengan labelnya. Isian rahasia hanya ditandai terisi; nilainya dibaca tim penerima setelah menjadi permohonan. */
    private function answers(Intake $i): array
    {
        $def = Definition::of($i->service->activeVersion);
        $out = [];
        foreach (ApplyFormPresenter::submissionCards($def, $def->phases()[0]) as $card) {
            foreach ($card['components'] as $c) {
                $v = $i->responses[$card['id']][$c['key']] ?? null;
                if (ComponentRules::isDisplay($c) || $c['type'] === 'upload' || $v === null || $v === '' || $v === []) {
                    continue;
                }
                $out[] = ['label' => $c['label'], 'value' => match (true) {
                    ! empty($c['secret']) => 'Rahasia, sudah diisi',
                    is_bool($v) => $v ? 'Ya' : 'Tidak',
                    $c['type'] === 'table' => count($v).' baris',
                    is_array($v) => implode(', ', $v),
                    default => (string) $v,
                }];
            }
        }

        return $out;
    }
}
