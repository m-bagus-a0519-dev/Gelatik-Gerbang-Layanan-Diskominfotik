<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Isian pendaftaran mandiri akun OPD. NIP dan jabatan opsional. */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'nip' => preg_replace('/\s+/', '', (string) $this->input('nip')) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'email' => 'required|email|max:200|unique:users,email',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\s-]{8,30}$/'],
            'opd_id' => 'required|integer|exists:opds,id',
            'nip' => 'nullable|digits:18',
            'title' => 'nullable|string|max:200',
            'password' => 'required|string|min:8|max:200|confirmed',
            'consent' => 'accepted',
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Email ini sudah terdaftar. Masuk, atau pakai Lupa kata sandi.',
            'phone.regex' => 'Nomor HP hanya boleh angka, spasi, dan tanda +.',
            'opd_id.required' => 'Pilih perangkat daerah Anda.',
            'nip.digits' => 'NIP terdiri dari 18 angka. Kosongkan bila bukan ASN.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Ulangan kata sandi tidak sama.',
            'consent.accepted' => 'Centang persetujuan untuk melanjutkan.',
        ];
    }
}
