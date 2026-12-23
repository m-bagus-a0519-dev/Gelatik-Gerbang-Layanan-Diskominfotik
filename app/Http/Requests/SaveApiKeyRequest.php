<?php

namespace App\Http\Requests;

use App\Models\ApiKey;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Isian kunci akses. Modul "layanan" memakai tingkat, layanan, dan webhook; modul "agen" memakai akun yang diwakili;
 * modul "aplikasi" memakai paket fitur dan versi minimum.
 */
class SaveApiKeyRequest extends FormRequest
{
    private function module(): string
    {
        return $this->route('key')?->module ?? (string) $this->input('module');
    }

    public function rules(): array
    {

        return [
            'module' => [$this->route('key') ? 'nullable' : 'required', Rule::in(array_keys(ApiKey::MODULES))],
            'name' => 'required|string|max:100',
            'owner' => 'nullable|string|max:150',
            'expires_at' => 'nullable|date|after:today',
            'rate_per_minute' => 'required|integer|between:1,600',
        ] + match ($this->module()) {
            'agen' => [
            'user_id' => ['required', $this->account()],
            'content_key_id' => ['nullable', Rule::exists('api_keys', 'id')->where('module', 'layanan')->whereNull('revoked_at')->where(fn ($q) => $q->where('level', '>=', 5))],
            ],
            'aplikasi' => [
                'packages' => 'required|array|min:1',
                'packages.*' => ['distinct', Rule::in(array_keys(ApiKey::PACKAGES))],
                'min_version' => ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,3}$/'],
            ],
            default => [
            'level' => 'required|integer|between:1,6',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer|exists:services,id',
            'webhook_url' => ['nullable', 'string', 'max:500', $this->httpsUrl()],
            ],
        };
    }

    public function messages(): array
    {
        return ['packages.required' => 'Pilih paket fitur aplikasi.', 'min_version.regex' => 'Tulis versi seperti 1.2.0.', 'content_key_id.exists' => 'Pilih kunci API Layanan tingkat 5 atau 6 yang masih berlaku.', 'user_id.required' => 'Pilih akun yang diwakili agen.', 'expires_at.after' => 'Tanggal berakhir harus setelah hari ini.'];
    }

    /** Kolom yang disimpan. Tanggal berakhir berlaku sampai akhir hari itu, waktu Jakarta. */
    public function attributesFor(?ApiKey $key): array
    {
        $d = collect($this->validated())->except('module')->all();
        $d['expires_at'] = filled($d['expires_at'] ?? null) ? Carbon::parse($d['expires_at'], 'Asia/Jakarta')->endOfDay()->utc() : null;
        if ($this->module() !== 'layanan') {
            return $d;
        }
        $d['service_ids'] = isset($d['service_ids']) ? array_values(array_unique(array_map('intval', $d['service_ids']))) : null;
        $d['webhook_url'] = $d['webhook_url'] ?? null;
        // Alamat berganti atau dikosongkan: catatan kegagalan lama tidak relevan lagi.
        if ($key && $key->webhook_url !== $d['webhook_url']) {
            $d += ['webhook_error' => null, 'webhook_failed_at' => null] + ($d['webhook_url'] ? [] : ['webhook_secret' => null]);
        }

        return $d;
    }

    private function account(): Closure
    {
        return function (string $attr, mixed $value, Closure $fail) {
            $u = User::where('is_active', true)->find((int) $value);
            if (! $u) {
                $fail('Pilih akun yang aktif.');
            } elseif ($u->isSuperadmin() && ! $this->user()->isSuperadmin()) {
                $fail('Hanya superadmin yang bisa membuat agen untuk akun superadmin.');
            }
        };
    }

    /** Webhook hanya ke HTTPS. Di komputer pengembang, http ke localhost dibolehkan untuk mencoba bot. */
    private function httpsUrl(): Closure
    {
        return function (string $attr, mixed $value, Closure $fail) {
            $p = parse_url((string) $value);
            $local = app()->environment('local', 'testing') && in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true);
            if (! filter_var($value, FILTER_VALIDATE_URL) || empty($p['host']) || (($p['scheme'] ?? '') !== 'https' && ! ($local && ($p['scheme'] ?? '') === 'http'))) {
                $fail('Alamat webhook harus berupa https://….');
            }
        };
    }
}
