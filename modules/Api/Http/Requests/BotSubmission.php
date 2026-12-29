<?php

namespace Modules\Api\Http\Requests;

use App\Integration\SubmissionCheck;
use App\Models\Opd;
use App\Models\Service;
use App\Workflow\TitleQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Modules\Api\Support\Submissions;

/** Kiriman bot. Isinya diperiksa dengan aturan yang sama dengan formulir web; untuk titipan, isian yang belum ada dibiarkan. */
class BotSubmission extends FormRequest
{
    private ?Service $service = null;

    public function rules(): array
    {
        return [
            'layanan' => 'required|string',
            'external_ref' => 'required|string|max:190',
            'contact_ref' => 'required|string|max:190',
            'pemohon.nama' => 'required|string|max:150',
            'pemohon.opd_id' => 'required|integer|exists:opds,id',
            'pemohon.email' => 'nullable|required_without:pemohon.hp|email|max:150',
            'pemohon.hp' => 'nullable|required_without:pemohon.email|string|max:30',
            'judul' => 'nullable|string|max:200',
            'isian' => 'array',
            'berkas' => 'array',
            'berkas.*.*' => 'file|max:'.config('portal.max_upload_kb'),
            'kebutuhan' => 'array',
            'kebutuhan.*.item_id' => 'required|integer',
            'kebutuhan.*.langkah' => 'required|string',
            'kebutuhan.*.isian' => 'array',
        ];
    }

    public function messages(): array
    {
        return ['pemohon.email.required_without' => 'Isi email atau nomor HP pemohon.', 'pemohon.hp.required_without' => 'Isi email atau nomor HP pemohon.', 'pemohon.opd_id.exists' => 'OPD tidak dikenal. Ambil id dari GET /api/v1/opd.'];
    }

    public function attributes(): array
    {
        return ['pemohon.nama' => 'nama pemohon', 'pemohon.opd_id' => 'OPD', 'pemohon.email' => 'email pemohon', 'pemohon.hp' => 'nomor HP pemohon', 'judul' => 'judul'];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->any()) {
                return;
            }
            if (! $this->service()) {
                $v->errors()->add('layanan', 'Layanan tidak ditemukan atau tidak dibuka untuk bot.');

                return;
            }
            $partial = $this->service()->bot_mode === 'intake';
            if (! $partial && blank($this->input('judul')) && ! TitleQuestion::for($this->service())) {
                $v->errors()->add('judul', 'Judul wajib diisi.');
            }
            SubmissionCheck::run($v, $this->service(), Opd::find($this->input('pemohon.opd_id')), Submissions::items($this->input('kebutuhan', [])),
                $this->input('isian', []), fn ($id, $key) => $this->file("berkas.{$id}.{$key}"), $partial);
        }];
    }

    /** Judul kiriman bot, atau jawaban pertanyaan yang dijadikan judul. */
    public function title(): ?string
    {
        return TitleQuestion::resolve($this->service(), $this->input('judul'), $this->input('isian'));
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        throw ValidationException::withMessages(Submissions::rename($validator->errors()->toArray()));
    }

    public function service(): ?Service
    {
        return $this->service ??= $this->attributes->get('kunci')->services()->where('code', (string) $this->input('layanan'))->first();
    }
}
