<?php

namespace Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use Closure;
use Illuminate\Http\Request;
use Modules\Agent\Support\ModelChat;
use Modules\Agent\Support\ModelSettings;
use RuntimeException;

/** Superadmin mengatur penyedia model asisten portal. Kuncinya disimpan terenkripsi dan tidak pernah dikirim ke peramban. */
class ModelSettingsController extends Controller
{
    public function update(Request $request)
    {
        $d = $request->validate([
            'url' => ['nullable', 'url:http,https', 'max:300', function (string $a, mixed $v, Closure $fail) {
                // http hanya untuk model yang berjalan di server ini sendiri.
                if (! str_starts_with((string) $v, 'https://') && ! in_array(parse_url((string) $v, PHP_URL_HOST), ['localhost', '127.0.0.1'], true)) {
                    $fail('Pakai alamat https://, atau http://localhost untuk model di server ini.');
                }
            }],
            'model' => 'required_with:url|nullable|string|max:120',
            'key' => 'nullable|string|max:500',
        ], ['model.required_with' => 'Isi nama modelnya.']);
        ModelSettings::save($d);
        Activity::log(null, 'assistant_model', ModelSettings::configured() ? 'Model asisten diatur ke '.ModelSettings::model().' ('.parse_url(ModelSettings::url(), PHP_URL_HOST).').' : 'Model asisten dikosongkan.', true);

        return back()->with('success', ModelSettings::configured() ? 'Model asisten disimpan. Coba tombol uji.' : 'Asisten kembali memakai pencarian biasa.');
    }

    public function test()
    {
        abort_unless(ModelSettings::configured(), 422);
        try {
            ModelChat::ping();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Model asisten menjawab dengan baik.');
    }
}
