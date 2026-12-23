<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\TeamMembership;
use App\Models\User;
use App\Support\AccountAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Isian akun di halaman Akun pengguna. Selain bentuk data, memeriksa jenis akun sebelum dan sesudah perubahan
 * (docs/19 §2), batas dua superadmin, dan perlindungan akun sendiri.
 */
class SaveAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Rute sudah dijaga kewenangan; jenis akunnya diperiksa di after() agar pesannya tampil di formulir.
    }

    protected function prepareForValidation(): void
    {
        // UA-1: email disimpan huruf kecil sehingga unik tanpa peka huruf besar-kecil.
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'email' => ['required', 'email', Rule::unique('users')->ignore($this->target()?->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'title' => 'nullable|string|max:200',
            'opd_id' => 'nullable|required_if:role,opd|exists:opds,id',
            'memberships' => 'array|max:10',
            'memberships.*.team_id' => 'required|distinct|exists:teams,id',
            'memberships.*.role' => ['required', Rule::in(array_keys(TeamMembership::ROLES))],
            'supervision_mode' => 'nullable|in:none,all,custom',
            'supervision_bidangs' => 'array',
            'supervision_bidangs.*' => 'string|max:60',
            'supervision_team_ids' => 'array',
            'supervision_team_ids.*' => 'integer|exists:teams,id',
            'is_active' => 'boolean',
            'password' => 'nullable|string|min:8',
            'random_password' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return ['opd_id.required_if' => 'Pilih OPD untuk operator.', 'memberships.*.team_id.distinct' => 'Tim yang sama dipilih dua kali.'];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->has('role')) {
                return;
            }
            $actor = $this->user();
            $target = $this->target();
            $role = Role::from($this->input('role'));
            $active = $this->boolean('is_active', true);
            foreach (array_filter([$target?->role, $role]) as $r) {
                if (! AccountAccess::canManage($actor, $r)) {
                    $v->errors()->add('role', "Anda tidak bisa mengelola akun {$r->label()}. Hubungi superadmin.");

                    return;
                }
            }
            // UA-3: hanya superadmin aktif yang dihitung.
            if ($role === Role::Superadmin && $active && $this->activeSuperadmins($target?->id) >= 2) {
                $v->errors()->add('role', 'Superadmin aktif paling banyak 2 akun.');
            }
            // UA-4: akun sendiri tidak bisa dinonaktifkan atau diturunkan jenisnya dari sini.
            if ($target?->is($actor) && (! $active || $role !== $target->role)) {
                $v->errors()->add('is_active', 'Anda tidak bisa menonaktifkan atau mengubah jenis akun Anda sendiri.');
            }
        }];
    }

    /** Superadmin aktif terakhir tidak boleh hilang. */
    public function removesLastSuperadmin(): bool
    {
        $t = $this->target();

        return $t && $t->isSuperadmin() && ($this->input('role') !== 'superadmin' || ! $this->boolean('is_active', true))
            && $this->activeSuperadmins($t->id) === 0;
    }

    /** Kolom tabel users dari isian yang sudah sah. */
    public function attributesForUser(): array
    {
        $d = $this->safe()->only(['name', 'email', 'role', 'title', 'opd_id', 'is_active']);
        if ($d['role'] !== Role::Opd->value) {
            $d['opd_id'] = null;
        }

        return $d;
    }

    /** @return list<array{team_id: int, role: string}> keanggotaan hanya untuk pegawai dinas */
    public function memberships(): array
    {
        return $this->input('role') === Role::Pegawai->value ? array_values($this->validated('memberships') ?? []) : [];
    }

    /** @return array{mode: string, bidangs: list<string>, team_ids: list<int>} lingkup hanya untuk pegawai dinas */
    public function supervision(): array
    {
        $mode = $this->input('role') === Role::Pegawai->value ? ($this->validated('supervision_mode') ?? 'none') : 'none';
        $custom = $mode === 'custom';

        return [
            'mode' => $mode,
            'bidangs' => $custom ? array_values(array_unique(array_filter(array_map('trim', $this->validated('supervision_bidangs') ?? [])))) : [],
            'team_ids' => $custom ? array_values(array_unique(array_map('intval', $this->validated('supervision_team_ids') ?? []))) : [],
        ];
    }

    private function target(): ?User
    {
        return $this->route('user');
    }

    private function activeSuperadmins(?int $exceptId): int
    {
        return User::where('role', Role::Superadmin->value)->where('is_active', true)->where('id', '!=', $exceptId)->count();
    }
}
