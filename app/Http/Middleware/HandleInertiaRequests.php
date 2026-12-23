<?php

namespace App\Http\Middleware;

use App\Http\Controllers\AuthController;
use App\Models\FeatureSwitch;
use App\Modules\Slots;
use App\Support\Access;
use App\Support\Branding;
use App\Support\HeroText;
use App\Support\MailSettings;
use App\Support\OpdAccounts;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** Data bersama untuk semua halaman React: identitas portal, pengguna, menu, notifikasi, sakelar aktif, pesan flash. */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $u = $request->user();

        return [
            ...parent::share($request),
            'app' => Branding::data() + [
                'demo' => (bool) config('portal.demo_login'),
                // Login demo hanya wajar di komputer pengembang; di tempat lain superadmin diperingatkan (tidak dikunci).
                'demo_warning' => (bool) config('portal.demo_login') && ! app()->environment('local', 'testing') && $u?->isSuperadmin(),
                // Lupa kata sandi lewat email hanya ditawarkan bila server emailnya sudah diatur.
                'mail_ready' => MailSettings::configured(),
            ],
            'auth' => $u ? [
                'user' => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'title' => $u->title,
                    'role' => $u->role->value, 'role_label' => $u->role->label(),
                    // Keanggotaan tim (Tahap A): satu orang bisa anggota beberapa tim dan koordinator tim lain.
                    'teams' => $u->memberships()->with('team')->get()->map(fn ($m) => [
                        'id' => $m->team->id, 'name' => $m->team->name, 'code' => $m->team->code, 'role' => $m->role,
                    ])->values(),
                    'can' => ['work' => $u->isWorker(), 'verify' => $u->isVerifier(), 'coordinate' => $u->isCoordinator(), 'supervise' => $u->isSupervisor()],
                    'supervision_label' => $u->supervisionLabel() ?: null,
                    'opd_level' => OpdAccounts::level($u)['key'] ?? null,
                    'opd' => $u->opd ? ['id' => $u->opd->id, 'name' => $u->opd->name, 'short' => $u->opd->short] : null,
                ],
                'nav' => Access::nav($u),
                // U-6: pengalih akun cepat di menu akun, hanya saat login demo aktif.
                'demo_accounts' => fn () => config('portal.demo_login') ? AuthController::demoAccounts() : [],
            ] : null,
            'notifications' => $u ? fn () => [
                'unread' => $u->unreadNotifications()->count(),
                'latest' => $u->notifications()->latest()->limit(6)->get()->map(fn ($n) => [
                    'id' => $n->id, 'read' => (bool) $n->read_at, 'created_at' => $n->created_at->toIso8601String(),
                ] + $n->data)->values(),
            ] : null,
            'hero' => fn () => HeroText::data(),
            'features' => fn () => FeatureSwitch::activeKeys(),
            'slots' => fn () => Slots::resolveAll([
                'user' => $u,
                'path' => $request->path(),
                'params' => $request->route()?->parameters() ?? [],
            ]),
            'upload' => fn () => ['max_kb' => Uploads::maxKb(), 'label' => Uploads::label(), 'types' => config('workflow.upload_types')],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                // Sandi acak akun baru: hanya untuk pengelola yang membuatnya, tampil sekali.
                'credential' => $request->session()->get('credential'),
                // Kunci akses baru dan rahasia webhook: tampil sekali.
                'api_key' => $request->session()->get('api_key'),
            ],
        ];
    }
}
