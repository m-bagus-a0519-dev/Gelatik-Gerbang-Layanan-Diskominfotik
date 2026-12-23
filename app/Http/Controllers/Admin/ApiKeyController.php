<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Capability;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveApiKeyRequest;
use App\Integration\ApiKeys;
use App\Models\Activity;
use App\Models\ApiKey;
use App\Models\FeatureSwitch;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Satu halaman untuk semua kunci akses: buat, batasi, tangguhkan, cabut (docs/21 §6, docs/23 §6). Kewenangan api.kelola. */
class ApiKeyController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();

        return Inertia::render('Admin/ApiKeys', [
            'keys' => ApiKey::with(['user', 'contentKey'])->orderByRaw('revoked_at is not null')->orderBy('name')->get()->map(fn (ApiKey $k) => $this->row($k)),
            'modules' => FeatureSwitch::whereIn('key', ['modul_api', 'modul_aplikasi', 'modul_agen'])->orderByDesc('key')->get(['id', 'key', 'status']),
            'canSwitch' => $u->hasCapability(Capability::Switches),
            'levels' => collect(ApiKey::LEVELS)->map(fn ($l, $n) => ['level' => $n, 'label' => $l[0], 'description' => $l[1]])->values(),
            'services' => Service::where('is_active', true)->where('bot_mode', '!=', 'none')->orderBy('name')->get(['id', 'name', 'bot_mode']),
            'accounts' => User::where('is_active', true)->when(! $u->isSuperadmin(), fn ($q) => $q->where('role', '!=', 'superadmin'))->with('opd', 'memberships.team')->orderBy('name')->get()
                ->map(fn (User $x) => ['id' => $x->id, 'name' => $x->name, 'unit' => $x->opd?->name ?? $x->unitLabel()]),
            'packages' => collect(ApiKey::PACKAGES)->map(fn ($p, $k) => ['key' => $k, 'label' => $p[0], 'description' => $p[1]])->values(),
            'endpoints' => ['aplikasi' => url('/api/aplikasi/v1'), 'api' => url('/api/v1'), 'mcp' => url('/mcp')],
        ]);
    }

    public function store(SaveApiKeyRequest $request)
    {
        [$key, $plain] = ApiKeys::issue($request->validated('module'), $request->attributesFor(null) + ['created_by' => $request->user()->id]);
        $secret = $this->newSecretIfNeeded($key);
        Activity::log(null, 'api_key', "Kunci {$key->name} (".ApiKey::MODULES[$key->module].') dibuat: '.$this->scope($key).'.', true);

        return back()->with('success', 'Kunci dibuat. Salin sekarang, karena hanya tampil sekali.')
            ->with('api_key', ['name' => $key->name, 'key' => $plain, 'secret' => $secret]);
    }

    public function update(SaveApiKeyRequest $request, ApiKey $key)
    {
        abort_if($key->revoked_at, 422, 'Kunci sudah dicabut.');
        $key->update($request->attributesFor($key));
        $secret = $this->newSecretIfNeeded($key);
        Activity::log(null, 'api_key', "Kunci {$key->name} diubah: ".$this->scope($key).'.', true);
        $back = back()->with('success', 'Kunci disimpan dan langsung berlaku.');

        return $secret ? $back->with('api_key', ['name' => $key->name, 'key' => null, 'secret' => $secret]) : $back;
    }

    /** Tangguhkan, aktifkan lagi, atau cabut. Berlaku pada panggilan berikutnya. */
    public function state(Request $request, ApiKey $key)
    {
        $s = $request->validate(['state' => 'required|in:suspend,resume,revoke'])['state'];
        abort_if($key->revoked_at, 422, 'Kunci sudah dicabut.');
        $key->update(match ($s) {
            'suspend' => ['suspended_at' => now()], 'resume' => ['suspended_at' => null], 'revoke' => ['revoked_at' => now()]
        });
        $label = ['suspend' => 'ditangguhkan', 'resume' => 'diaktifkan lagi', 'revoke' => 'dicabut'][$s];
        Activity::log(null, 'api_key', "Kunci {$key->name} {$label}.", true);

        return back()->with('success', "Kunci {$label}.");
    }

    public function secret(ApiKey $key)
    {
        abort_unless($key->webhook_url && ! $key->revoked_at, 422);
        $key->update(['webhook_secret' => $secret = Str::random(40)]);
        Activity::log(null, 'api_key', "Rahasia webhook kunci {$key->name} dibuat ulang.", true);

        return back()->with('success', 'Rahasia webhook diganti.')->with('api_key', ['name' => $key->name, 'key' => null, 'secret' => $secret]);
    }

    private function newSecretIfNeeded(ApiKey $key): ?string
    {
        if (! $key->webhook_url || $key->webhook_secret) {
            return null;
        }
        $key->update(['webhook_secret' => $secret = Str::random(40)]);

        return $secret;
    }

    private function scope(ApiKey $k): string
    {
        return match ($k->module) {
            'agen' => 'mewakili '.$k->user?->email,
            'aplikasi' => 'paket '.implode(', ', $k->packages ?? []),
            default => "tingkat {$k->level}, ".($k->service_ids === null ? 'semua layanan yang dibuka' : count($k->service_ids).' layanan'),
        };
    }

    private function row(ApiKey $k): array
    {
        return $k->only(['id', 'module', 'name', 'owner', 'prefix', 'level', 'service_ids', 'rate_per_minute', 'user_id', 'content_key_id', 'webhook_url', 'webhook_error', 'packages', 'min_version']) + [
            'user' => $k->user?->name, 'devices' => $k->module === 'aplikasi' ? $k->devices()->count() : 0, 'content_key' => $k->contentKey?->name,
            'expires_at' => $k->expires_at?->timezone('Asia/Jakarta')->toDateString(),
            'last_used_at' => $k->last_used_at?->toIso8601String(), 'webhook_failed_at' => $k->webhook_failed_at?->toIso8601String(),
            'state' => $k->revoked_at ? 'revoked' : ($k->suspended_at ? 'suspended' : 'active'), 'blocked' => $k->blockedReason(),
        ];
    }
}
