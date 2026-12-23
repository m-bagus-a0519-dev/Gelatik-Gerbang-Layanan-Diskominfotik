<?php

namespace App\Http\Requests;

use App\Models\Opd;
use App\Support\OnBehalf;

/** Pengajuan dari surat resmi: formulir layanan yang sama dengan OPD, ditambah data surat dan kontak pemohon (docs/20 §2). */
class SubmitLetterRequest extends SubmitServiceRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->route('service')->allow_letter && OnBehalf::canEnter($this->user());
    }

    public function rules(): array
    {
        return parent::rules() + [
            'letter' => 'required|array',
            'letter.number' => 'required|string|max:100',
            'letter.date' => 'required|date|before_or_equal:'.now('Asia/Jakarta')->toDateString(),
            'letter.file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:'.config('portal.max_upload_kb'),
            'letter.contact_name' => 'required|string|max:150',
            'letter.contact_email' => 'nullable|required_without:letter.contact_phone|email|max:150',
            'letter.contact_phone' => 'nullable|required_without:letter.contact_email|string|max:30',
            'letter.signatory' => 'nullable|string|max:150',
        ];
    }

    public function messages(): array
    {
        return [
            'letter.contact_email.required_without' => 'Isi email atau nomor HP kontak.',
            'letter.contact_phone.required_without' => 'Isi email atau nomor HP kontak.',
            'letter.date.before_or_equal' => 'Tanggal surat tidak boleh setelah hari ini.',
        ];
    }

    public function attributes(): array
    {
        return ['letter.number' => 'nomor surat', 'letter.date' => 'tanggal surat', 'letter.file' => 'pindaian surat',
            'letter.contact_name' => 'nama kontak', 'letter.contact_email' => 'email', 'letter.contact_phone' => 'nomor HP', 'letter.signatory' => 'penandatangan'];
    }

    protected function opd(): ?Opd
    {
        return $this->route('opd');
    }
}
