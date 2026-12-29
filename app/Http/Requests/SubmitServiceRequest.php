<?php

namespace App\Http\Requests;

use App\Integration\Intakes;
use App\Integration\SubmissionCheck;
use App\Models\Intake;
use App\Models\Opd;
use App\Models\Service;
use App\Workflow\CardValueRules;
use App\Workflow\ComponentRules;
use App\Workflow\TitleQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Validasi pengajuan OPD: bentuk data, item harus milik tahap layanan ini dan isian wajibnya terisi,
 * serta isian kartu pengajuan fase pertama (aturan di SubmissionCheck dan CardValueRules).
 */
class SubmitServiceRequest extends FormRequest
{
    private ?Intake $intake = null;

    public function authorize(): bool
    {
        $service = $this->route('service');

        return $service instanceof Service && ! $service->closedMessage();
    }

    /** Layanan ditutup atau dihapus saat formulir sedang diisi: kembali ke formulir dengan penjelasan, bukan "tidak berhak". */
    protected function failedAuthorization(): void
    {
        $service = $this->route('service');
        if ($service instanceof Service && ($message = $service->closedMessage())) {
            throw ValidationException::withMessages(['title' => $message]);
        }
        parent::failedAuthorization();
    }

    /** Judul bisa diambil dari jawaban OPD (TitleQuestion). Bila jawabannya kosong, galatnya muncul di pertanyaan itu. */
    protected function prepareForValidation(): void
    {
        $this->merge(['title' => TitleQuestion::resolve($this->route('service'), $this->input('title'), $this->input('cards'))]);
    }

    public function rules(): array
    {
        return [
            'title' => [TitleQuestion::for($this->route('service')) ? 'nullable' : 'required', 'string', 'max:'.TitleQuestion::MAX],
            'items' => 'array',
            'items.*.package_item_id' => 'required|exists:package_items,id',
            'items.*.stage_key' => 'required|string',
            'items.*.data' => 'array',
            'cards' => 'array',
            'intake_id' => 'nullable|integer',
            'kept' => 'array',
            'files' => 'array',
            'files.*.*' => 'file|max:'.config('portal.max_upload_kb'),
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $v->errors()->any() || $this->checkContent($v)];
    }

    /** OPD yang diajukan: milik akun yang login. Pengajuan dari surat menggantinya dengan OPD pilihan petugas. */
    protected function opd(): ?Opd
    {
        return $this->user()?->opd;
    }

    private function checkContent(Validator $v): void
    {
        $files = $this->submissionFiles();
        SubmissionCheck::run($v, $this->route('service'), $this->opd(), $this->input('items', []), $this->input('cards', []), fn ($id, $key) => $files[$id][$key] ?? null);
    }

    /** Titipan dari bot yang sedang dilanjutkan pemilik akun ini, atau null. */
    public function intake(): ?Intake
    {
        return $this->intake ??= Intakes::forForm($this->user(), $this->route('service'), $this->input('intake_id'));
    }

    /** Berkas unggahan ditambah berkas titipan yang dipertahankan pemohon (kept). @return array<string, array<string, UploadedFile>> */
    public function submissionFiles(): array
    {
        $files = $this->file('files', []);
        if ($i = $this->intake()) {
            foreach ((array) $this->input('kept', []) as $card => $keys) {
                foreach (array_keys((array) $keys) as $key) {
                    if (! isset($files[$card][$key]) && ($f = Intakes::upload($i, (string) $card, (string) $key))) {
                        $files[$card][$key] = $f;
                    }
                }
            }
        }

        return $files;
    }

    /**
     * Periksa isian kartu pengajuan (dipakai juga kartu pembuka fase). $file(id, kunci) mengembalikan berkas unggahan atau null.
     */
    public static function checkCards(Validator $v, array $cards, array $input, callable $file, string $prefix = 'cards'): void
    {
        foreach ($cards as $c) {
            foreach ($c['components'] as $comp) {
                if (ComponentRules::isDisplay($comp) || ! CardValueRules::visible($comp, $c['components'], $input[$c['id']] ?? [])) {
                    continue;
                }
                $key = "{$prefix}.{$c['id']}.{$comp['key']}";
                if ($comp['type'] === 'upload') {
                    $f = $file($c['id'], $comp['key']);
                    if (! empty($comp['required']) && ! $f) {
                        $v->errors()->add($key, "{$comp['label']} wajib diunggah.");
                    } elseif ($f instanceof UploadedFile && ($msg = CardValueRules::fileError($comp, $f))) {
                        $v->errors()->add($key, $msg);
                    }

                    continue;
                }
                $value = CardValueRules::normalize($comp, $input[$c['id']][$comp['key']] ?? null);
                if ($msg = CardValueRules::error($comp, $value)) {
                    $v->errors()->add($key, $msg);
                }
            }
        }
    }
}
