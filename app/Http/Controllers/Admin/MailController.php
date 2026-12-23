<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\FeatureSwitch;
use App\Models\PushSubscription;
use App\Models\SiteSetting;
use App\Notifications\PortalMail;
use App\Notifications\PortalNotification;
use App\Push\PushSettings;
use App\Support\MailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/** Superadmin mengatur server email, notifikasi perangkat, dan pendaftaran mandiri dalam satu halaman (docs/18 §3, docs/14 §4). */
class MailController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('Admin/Email', [
            'settings' => MailSettings::forForm(),
            'configured' => MailSettings::configured(),
            'encryptions' => MailSettings::ENCRYPTIONS,
            'push' => ['enabled' => PushSettings::enabled(), 'email' => SiteSetting::read('email_cadangan') === '1', 'devices' => PushSubscription::count(),
                'users' => PushSubscription::distinct()->count('user_id'), 'secure' => $request->secure() || in_array($request->getHost(), ['localhost', '127.0.0.1'], true)],
            'registration' => FeatureSwitch::where('key', 'pendaftaran_mandiri')->first(['id', 'status']),
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'host' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => 'required|integer|between:1,65535',
            'encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'username' => 'nullable|string|max:200',
            'password' => 'nullable|string|max:500',
            'from_address' => 'required|email|max:200',
            'from_name' => 'nullable|string|max:100',
        ], ['host.regex' => 'Isi nama server saja, mis. smtp.contoh.go.id.']);
        MailSettings::save($d);
        Activity::log(null, 'mail_settings', 'Konfigurasi email diperbarui (server '.$d['host'].').', true);

        return back()->with('success', 'Konfigurasi disimpan. Kirim email uji untuk memastikan.');
    }

    /** Sakelar notifikasi perangkat dan email cadangan (docs/14 §4). */
    public function notifications(Request $request)
    {
        $d = $request->validate(['push' => 'sometimes|boolean', 'email' => 'sometimes|boolean']);
        try {
            isset($d['push']) && PushSettings::toggle((bool) $d['push']);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        isset($d['email']) && PushSettings::setEmailFallback((bool) $d['email']);
        Activity::log(null, 'push_settings', 'Notifikasi perangkat '.(PushSettings::enabled() ? 'aktif' : 'mati').', email cadangan '.(PushSettings::emailFallback() ? 'aktif' : 'mati').'.', true);

        return back()->with('success', 'Setelan notifikasi disimpan.');
    }

    /** Kirim notifikasi uji ke perangkat milik superadmin sendiri. */
    public function testPush(Request $request)
    {
        $u = $request->user();
        if (! PushSubscription::where('user_id', $u->id)->exists()) {
            return back()->with('error', 'Akun Anda belum menyalakan notifikasi di perangkat mana pun.');
        }
        $u->notify(new PortalNotification('Notifikasi uji', 'Bila ini muncul di perangkat Anda, pengiriman sudah berfungsi.', '/beranda', 'success', 'Notifikasi uji', 'Pengiriman berfungsi'));

        return back()->with('success', 'Notifikasi uji dikirim ke perangkat Anda.');
    }

    public function test(Request $request)
    {
        $to = $request->validate(['to' => 'required|email'])['to'];
        if (! MailSettings::configured()) {
            return back()->with('error', 'Simpan konfigurasi email dulu.');
        }
        try {
            Notification::route('mail', $to)->notifyNow(new PortalMail('Email uji', ['Email ini dikirim dari halaman Konfigurasi email. Bila Anda membacanya, pengiriman sudah berfungsi.']));
        } catch (Throwable $e) {
            return back()->with('error', 'Email uji gagal: '.Str::limit($e->getMessage(), 200));
        }
        MailSettings::markTested();

        return back()->with('success', "Email uji terkirim ke {$to}. Periksa kotak masuknya.");
    }
}
