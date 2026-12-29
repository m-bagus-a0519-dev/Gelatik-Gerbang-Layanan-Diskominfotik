<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Service;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Devices;
use App\Support\FeaturedServices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

/** Halaman depan publik, masuk lewat dialog, keluar, dan login cepat akun demo (hanya bila config portal.demo_login aktif). */
class AuthController extends Controller
{
    /** Halaman depan publik "/" untuk tamu; pengguna yang sudah masuk langsung ke /beranda. */
    public function home(Request $request)
    {
        if (Auth::check()) {
            return redirect('/beranda');
        }

        // Dibuka dari ikon aplikasi: langsung tampilkan dialog masuk (docs/14 §5).
        return $this->renderPublic($request, $request->query('sumber') === 'pwa');
    }

    /** Rute /login tetap ada (tautan langsung, sesi habis, PWA) dan menampilkan halaman depan dengan dialog terbuka. */
    public function show(Request $request)
    {
        return $this->renderPublic($request, true);
    }

    private function renderPublic(Request $request, bool $openLogin)
    {
        $services = Service::where('is_active', true)
            ->whereNotNull('active_version_id')
            ->orderByDesc('featured')
            ->orderBy('featured_order')
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'icon', 'category', 'description', 'keywords', 'estimate_label', 'featured', 'featured_order', 'is_fast']);

        return Inertia::render('Public/Home', [
            'services' => $services,
            'featured' => FeaturedServices::list(6),
            'featuredSettings' => FeaturedServices::settings(),
            'demoAccounts' => self::demoAccounts(),
            'openLogin' => $openLogin,
            'intended' => $this->safeIntended($request->session()->get('url.intended')),
        ]);
    }

    /** Akun demo untuk masuk cepat dan pengalih akun (hanya bila PORTAL_DEMO_LOGIN aktif), dikelompokkan menurut pekerjaannya. */
    public static function demoAccounts(): array
    {
        if (! config('portal.demo_login')) {
            return [];
        }

        return User::with(['memberships.team', 'supervisionScopes.team', 'opd'])->where('is_active', true)->orderBy('id')->get()->map(fn (User $u) => [
            'email' => $u->email, 'name' => $u->name, 'role' => $u->role->value, 'role_label' => $u->role->label(),
            'group' => match (true) {
                $u->role === Role::Opd => 'Perangkat Daerah',
                $u->role === Role::Pegawai && $u->isVerifier() => 'Tim Verifikasi',
                $u->role === Role::Pegawai && $u->isWorker() => 'Tim layanan',
                $u->role === Role::Pimpinan || $u->isCoordinator() || $u->isSupervisor() => 'Pimpinan dan koordinator',
                default => 'Pengelola',
            },
            'unit' => $u->opd?->name ?? (implode(' · ', array_filter([$u->membershipLabel(), $u->role === Role::Pegawai && $u->supervisionLabel() ? 'Awasi: '.$u->supervisionLabel() : ''])) ?: $u->title),
        ])->values()->all();
    }

    public function login(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'intended' => 'nullable|string|max:300',
        ]);
        $intended = $this->safeIntended($data['intended'] ?? null);
        unset($data['intended']);

        if (! Auth::attempt($data + ['is_active' => true])) {
            return back()->withErrors(['email' => 'Email atau kata sandi salah.']);
        }
        $request->session()->regenerate();
        Activity::log(null, 'login', Auth::user()->name.' masuk.', true);
        // Hanya aplikasi terpasang yang diingat 30 hari; peramban biasa mengikuti umur sesi (docs/14 §7).
        if ($request->boolean('aplikasi')) {
            Devices::rememberWeb($request, Auth::user());
        }

        return $this->redirectAfterLogin($request, Auth::user(), $intended);
    }

    /** Login cepat akun demo. Hanya aktif bila config portal.demo_login = true. */
    public function demo(Request $request)
    {
        abort_unless(config('portal.demo_login'), 404);
        $user = User::where('email', $request->input('email'))->where('is_active', true)->firstOrFail();
        $intended = $this->safeIntended($request->input('intended'));
        if (Auth::check()) {
            Activity::log(null, 'demo_switch', Auth::user()->name." berganti akun demo ke {$user->name}.", true);
        }
        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectAfterLogin($request, $user, $intended);
    }

    /** Hanya terima path internal yang aman (dimulai satu garis miring, tanpa host/skema luar). */
    private function safeIntended(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        $trimmed = trim($url);
        if (! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return null;
        }
        $parts = parse_url($trimmed);
        if (! is_array($parts) || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }
        $path = $parts['path'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, '/')) {
            return null;
        }

        return isset($parts['query']) ? "{$path}?{$parts['query']}" : $path;
    }

    private function redirectAfterLogin(Request $request, User $user, ?string $intended)
    {
        $target = $intended ?? $this->safeIntended($request->session()->pull('url.intended'));
        // Rute /layanan/... khusus operator OPD; peran internal tetap diarahkan ke /beranda agar tidak 403.
        if ($target && str_starts_with($target, '/layanan') && $user->role !== Role::Opd) {
            $target = null;
        }

        return redirect($target ?: '/beranda');
    }

    public function logout(Request $request)
    {
        if ($id = $request->session()->get('perangkat_id')) {
            UserDevice::whereKey($id)->delete(); // langganan notifikasinya ikut terhapus
            Cookie::queue(Cookie::forget(Devices::COOKIE));
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
