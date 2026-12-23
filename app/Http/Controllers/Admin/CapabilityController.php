<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Capability;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Superadmin memberi atau mencabut kewenangan tambahan satu akun admin website (docs/19 §3). Tanpa isian alasan. */
class CapabilityController extends Controller
{
    public function update(Request $request, User $user)
    {
        if ($user->role !== Role::AdminWeb || ! $user->is_active) {
            throw ValidationException::withMessages(['capabilities' => 'Kewenangan tambahan hanya untuk admin website yang aktif.']);
        }
        $allowed = array_map(fn (Capability $c) => $c->value, Capability::inheritable());
        $want = $request->validate(['capabilities' => 'present|array', 'capabilities.*' => ['string', Rule::in($allowed)]])['capabilities'];
        $have = $user->capabilities->map(fn ($c) => $c->capability->value)->all();

        $added = array_diff(array_unique($want), $have);
        $removed = array_diff($have, $want);
        $user->capabilities()->whereIn('capability', $removed)->delete();
        foreach ($added as $code) {
            $user->capabilities()->create(['capability' => $code, 'granted_by' => $request->user()->id]);
        }
        $user->unsetRelation('capabilities');
        $names = fn (array $codes) => implode(', ', array_map(fn ($c) => lcfirst(preg_replace('/^Boleh /', '', Capability::from($c)->label())), $codes));
        $parts = array_filter([$added ? 'diberi: '.$names($added) : null, $removed ? 'dicabut: '.$names($removed) : null]);
        if ($parts) {
            Activity::log(null, 'capability', "Kewenangan tambahan {$user->email} ".implode('; ', $parts).'.', true);
        }

        return back()->with('success', 'Kewenangan disimpan dan langsung berlaku.');
    }
}
