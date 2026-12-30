<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAccountRequest;
use App\Models\RequestStage;
use App\Models\User;
use App\Support\AccountPresenter;
use App\Support\AccountWriter;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Daftar, pembuatan, dan perubahan akun. Aturan isian di SaveAccountRequest, penyimpanan di AccountWriter. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Admin/Users', AccountPresenter::page($request));
    }

    public function store(SaveAccountRequest $request)
    {
        [$u, $random] = AccountWriter::create($request);

        return $this->done('Akun dibuat.', $u, $random);
    }

    public function update(SaveAccountRequest $request, User $user)
    {
        if ($request->removesLastSuperadmin()) {
            return back()->with('error', 'Superadmin terakhir tidak bisa diubah atau dinonaktifkan.');
        }
        $random = AccountWriter::update($user, $request);
        // UA-5: tahap yang masih dipegang orang ini di tim yang tidak lagi ia ikuti perlu dialihkan.
        $held = $user->role === Role::Opd ? collect() : RequestStage::with('request')->where('assignee_id', $user->id)->whereIn('status', ['in_progress', 'waiting_opd', 'review'])
            ->get()->filter(fn ($s) => ! $user->is_active || ! in_array($s->team_id, $user->workTeamIds()));

        return $this->done('Akun diperbarui.'.($held->isNotEmpty()
            ? ' Perhatian: ia masih memegang '.$held->count().' langkah ('.$held->map(fn ($s) => "{$s->request->ticket_no} {$s->name}")->implode(', ').'). Minta timnya menekan Alihkan.'
            : ''), $user, $random);
    }

    /** Sandi acak hanya dikirim sekali lewat flash; tidak disimpan dan tidak dicatat di audit. */
    private function done(string $message, User $u, ?string $random)
    {
        return back()->with('success', $message)
            ->with('credential', $random ? ['name' => $u->name, 'email' => $u->email, 'role' => $u->role->label(), 'password' => $random] : null);
    }
}
