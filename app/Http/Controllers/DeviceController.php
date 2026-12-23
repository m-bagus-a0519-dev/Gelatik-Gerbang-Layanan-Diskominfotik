<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserDevice;
use App\Push\PushSettings;
use App\Support\AccountAccess;
use App\Support\Devices;
use App\Support\Passwords;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Perangkat yang masuk, langganan notifikasi perangkat, dan konfirmasi kata sandi (docs/14 §3, §4, §7). */
class DeviceController extends Controller
{
    public function index(Request $request)
    {
        $current = $request->attributes->get('perangkat')?->id ?? $request->session()->get('perangkat_id');

        return Inertia::render('Account/Devices', [
            'days' => Devices::DAYS,
            'devices' => UserDevice::with('key')->where('user_id', $request->user()->id)->where('expires_at', '>', now())->latest('last_seen_at')->get()->map(fn (UserDevice $d) => [
                'id' => $d->id, 'name' => $d->name, 'app' => $d->key?->name, 'current' => $d->id === $current,
                'last_seen_at' => $d->last_seen_at->toIso8601String(), 'created_at' => $d->created_at->toIso8601String(),
                'push' => PushSubscription::where('user_device_id', $d->id)->exists(),
            ]),
        ]);
    }

    public function destroy(Request $request, UserDevice $device)
    {
        abort_unless($device->user_id === $request->user()->id, 404);
        $device->delete();
        Activity::log(null, 'device_revoked', "{$request->user()->name} mengeluarkan perangkat {$device->name}.", true);

        return back()->with('success', 'Perangkat dikeluarkan.');
    }

    /** Pengelola akun mengeluarkan satu akun dari semua perangkat, mis. saat HP pegawai hilang. */
    public function revokeAll(Request $request, User $user)
    {
        abort_unless(AccountAccess::canManage($request->user(), $user->role), 403);
        $n = Devices::revokeAll($user);
        Passwords::endOtherSessions($user, $user->is($request->user()) ? $request->session()->getId() : null);
        Activity::log(null, 'device_revoked', "{$user->name} dikeluarkan dari semua perangkat.", true);

        return back()->with('success', "{$user->name} dikeluarkan dari semua perangkat".($n ? " ({$n} perangkat diingat)" : '').'.');
    }

    public function confirmPassword(Request $request)
    {
        $request->validate(['password' => 'required|current_password'], ['password.current_password' => 'Kata sandi salah.']);
        $id = $request->attributes->get('perangkat')?->id ?? $request->session()->get('perangkat_id');
        UserDevice::whereKey($id)->update(['needs_password' => false, 'last_seen_at' => now()]);

        return back()->with('success', 'Kata sandi benar. Tekan tombol kirim sekali lagi.');
    }

    /** Simpan langganan peramban, atau token FCM dari aplikasi. Dipanggil setiap aplikasi dibuka supaya selalu cocok. */
    public function subscribe(Request $request)
    {
        $d = $request->validate([
            'platform' => ['required', Rule::in(['web', 'android', 'ios'])],
            'endpoint' => ['required', 'string', 'max:2000', function ($a, $v, $fail) use ($request) {
                if ($request->input('platform') === 'web' && ! PushSettings::allowedEndpoint((string) $v)) {
                    $fail('Alamat langganan tidak dikenal.');
                }
            }],
            'keys.p256dh' => 'required_if:platform,web|nullable|string|max:120',
            'keys.auth' => 'required_if:platform,web|nullable|string|max:60',
        ]);
        PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $d['endpoint'])], [
            'user_id' => $request->user()->id, 'platform' => $d['platform'], 'endpoint' => $d['endpoint'],
            'user_device_id' => $request->attributes->get('perangkat')?->id ?? $request->session()->get('perangkat_id'),
            'p256dh' => $d['keys']['p256dh'] ?? null, 'auth' => $d['keys']['auth'] ?? null, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request)
    {
        $endpoint = $request->validate(['endpoint' => 'required|string|max:2000'])['endpoint'];
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }
}
