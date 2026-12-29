<?php

namespace App\Workflow;

use App\Models\Attachment;
use App\Models\Card;
use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\WorkingDays;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Mengatur kartu yang tampil ke OPD: membuat salinan kartu paket atau kartu sistem (config/workflow.php),
 * menyimpan isian/berkas OPD, dan menandai tahap "menunggu OPD" selama ada kartu permintaan terbuka.
 * Mesin alur tidak tahu bagaimana kartu ditampilkan; ia hanya menyimpan komponen dan isian.
 */
class CardService
{
    /** Salin kartu paket (atau kartu bebas bila $card null) menjadi kartu permohonan. */
    public function instantiate(ServiceRequest $r, ?RequestStage $stage, ?Card $card, array $override = []): CardInstance
    {
        $kind = $override['kind'] ?? $card?->kind ?? 'request';
        $components = $override['components'] ?? $card?->components ?? [];
        $readOnly = $kind === 'info' && empty($components); // kartu informasi tanpa isian hanya untuk dibaca

        return CardInstance::create(array_merge([
            'service_request_id' => $r->id,
            'request_stage_id' => $stage?->id,
            'card_id' => $card?->id,
            'title' => $card?->title ?? 'Kartu',
            'description' => $card?->description,
            'kind' => $kind,
            'components' => $components,
            'status' => $readOnly ? 'closed' : 'open',
        ], $override));
    }

    /** Buat kartu sistem dari config/workflow.php → system_cards.{key}. */
    public function system(ServiceRequest $r, ?RequestStage $stage, string $key, array $vars = [], array $override = []): CardInstance
    {
        $tpl = config("workflow.system_cards.{$key}");
        $title = strtr($tpl['title'], collect($vars)->mapWithKeys(fn ($v, $k) => [":{$k}" => $v])->all());

        return $this->instantiate($r, $stage, null, array_merge([
            'title' => $title, 'kind' => $tpl['kind'], 'components' => $tpl['components'],
            'purpose' => in_array($key, ['perbaikan', 'tanya_opd', 'opening'], true) ? $key : 'card',
        ], $override));
    }

    /**
     * Kartu "saat pengajuan" untuk fase: kartu layanan fase itu (ditempel di tahap verifikasinya), kartu Tim Verifikasi
     * yang terdaftar di phase.ver_cards (bentuk lama), dan kartu "saat pengajuan" paket tahap fase itu kecuali yang
     * isian wajibnya sudah disediakan kartu layanan. Untuk fase pertama isiannya langsung tersimpan dari formulir.
     *
     * @param  array  $responses  [id kartu paket | "s_<kunci kartu layanan>" => [kunci => nilai]]
     */
    public function createSubmissionCards(ServiceRequest $r, array $phaseDef, array $responses = [], array $files = []): void
    {
        $def = Definition::of($r->version);
        $fields = $def->fieldsUpTo($phaseDef['key']);
        $stages = RequestStage::where('service_request_id', $r->id)->where('phase_key', $phaseDef['key'])->get();
        $ver = $stages->firstWhere('type', 'verification');
        $fill = function (CardInstance $ci, string|int $formId) use ($responses, $files) {
            if (array_key_exists($formId, $responses) || array_key_exists($formId, $files)) {
                $this->storeResponses($ci, $responses[$formId] ?? [], $files[$formId] ?? [], auth()->user(), false);
            }
        };
        foreach ($phaseDef['service_cards'] ?? [] as $sc) {
            $ci = $this->instantiate($r, $ver, null, [
                'title' => $sc['title'], 'description' => $sc['description'] ?? null, 'kind' => 'request',
                'components' => $sc['components'] ?? [], 'purpose' => 'service', 'service_card_key' => $sc['key'],
            ]);
            $fill($ci, ServiceCards::FORM_PREFIX.$sc['key']);
        }
        foreach ($stages->whereIn('type', ['verification', 'team'])->whereNotNull('package_id') as $stage) {
            foreach ($def->packages()->cards($stage->package->code, 'submission') as $card) {
                if ($stage->type === 'verification' && ! in_array($card->id, $phaseDef['ver_cards'] ?? [], false)) {
                    continue;
                }
                if (ServiceCards::covers($fields, $card->components ?? [])) {
                    continue;
                }
                $fill($this->instantiate($r, $stage, $card), $card->id);
            }
        }
    }

    /**
     * Kartu paket tahap dengan waktu tampil tertentu (stage_start / complete). Kartu "saat tahap dimulai" yang isian
     * wajibnya sudah dikumpulkan kartu layanan tidak dimunculkan lagi (temuan S-6: OPD tidak mengisi dua kali).
     */
    public function packageCards(RequestStage $s, string $showWhen)
    {
        if (! $s->package_id) {
            return collect();
        }
        $def = Definition::of($s->request->version);
        $cards = $def->packages()->cards($s->package->code, $showWhen);
        if ($showWhen !== 'stage_start') {
            return $cards;
        }
        // Layanan yang disusun sekarang menanyakan semuanya di formulir OPD (docs/28 R0); versi terbit lama tetap memunculkannya.
        if (! empty($def->stageDef($s->phase_key, $s->stage_key)['asked_up_front'])) {
            return $cards->where('kind', '!=', 'request')->values();
        }
        $fields = $def->fieldsUpTo($s->phase_key);

        return $cards->reject(fn (Card $c) => ServiceCards::covers($fields, $c->components ?? []))->values();
    }

    /** Simpan isian dan berkas OPD. Bila $validate, komponen wajib harus terisi. */
    public function storeResponses(CardInstance $ci, array $values, array $files, ?User $user, bool $validate): void
    {
        $out = [];
        foreach ($ci->components ?? [] as $c) {
            $key = $c['key'];
            if (ComponentRules::isDisplay($c)) {
                continue;
            }
            if (! CardValueRules::visible($c, $ci->components, $values)) {
                $out[$key] = null; // isian bersyarat yang tidak tampil: tidak wajib, tidak disimpan

                continue;
            }
            if ($c['type'] === 'upload') {
                $file = $files[$key] ?? null;
                if ($file instanceof UploadedFile && ($msg = CardValueRules::fileError($c, $file))) {
                    throw ValidationException::withMessages(["values.{$key}" => $msg]);
                }
                if ($file instanceof UploadedFile) {
                    $a = Attachment::create([
                        'service_request_id' => $ci->service_request_id, 'card_instance_id' => $ci->id, 'component_key' => $key,
                        'path' => $file->store("permohonan/{$ci->service_request_id}"), 'original_name' => $file->getClientOriginalName(),
                        'size' => $file->getSize(), 'uploaded_by' => $user?->id ?? 0,
                    ]);
                    $out[$key] = ['attachment_id' => $a->id, 'name' => $a->original_name];
                } elseif ($validate && ! empty($c['required'])) {
                    throw ValidationException::withMessages(["values.{$key}" => "{$c['label']} wajib diunggah."]);
                }

                continue;
            }
            $v = CardValueRules::normalize($c, $values[$key] ?? null);
            if ($validate && ($msg = CardValueRules::error($c, $v))) {
                throw ValidationException::withMessages(["values.{$key}" => $msg]);
            }
            $out[$key] = $v;
        }
        $ci->update(['responses' => $out, 'status' => 'responded', 'responded_by' => $user?->id, 'responded_at' => now()]);
    }

    public function hasOpenRequestCards(RequestStage $s): bool
    {
        if (CardInstance::where('request_stage_id', $s->id)->where('kind', 'request')->where('status', 'open')->exists()) {
            return true;
        }
        // Celah paralel StartCards: bila tim paralel lain sudah memunculkan formulir susulan yang isiannya ikut dibutuhkan tahap ini dan belum dijawab OPD.
        $card = collect(Definition::of($s->request->version)->allTeamStages())->firstWhere('key', $s->stage_key)['start_card'] ?? null;
        if (! $card) {
            return false;
        }
        $neededKeys = array_column($card['components'] ?? [], 'key');

        return CardInstance::where('service_request_id', $s->service_request_id)
            ->where('service_card_key', $card['key'])
            ->where('kind', 'request')
            ->where('status', 'open')
            ->get()
            ->contains(fn ($ci) => (bool) array_intersect($neededKeys, array_column($ci->components ?? [], 'key')));
    }

    /** Tahap tim berstatus "menunggu OPD" selama masih ada kartu permintaan terbuka. */
    public function syncWaitingOpd(RequestStage $s): void
    {
        $s->refresh();
        if ($s->type !== 'team' || ! in_array($s->status, StageGuard::STARTED, true)) {
            return;
        }
        self::setStatus($s, $this->hasOpenRequestCards($s) ? 'waiting_opd' : 'in_progress');
    }

    /**
     * Ubah status tahap sambil mencatat waktu menunggu OPD (Fitur baris 51): masuk "menunggu OPD" memulai jam,
     * keluar darinya menambahkan lamanya ke opd_wait_seconds, dihitung hari kerja, sehingga lama perbaikan OPD tidak terbaca sebagai waktu tim.
     */
    public static function setStatus(RequestStage $s, string $status, array $extra = []): void
    {
        $was = $s->status === 'waiting_opd';
        $now = $status === 'waiting_opd';
        if (! $was && $now) {
            $extra['waiting_since'] = now();
        } elseif ($was && ! $now && $s->waiting_since) {
            $extra['opd_wait_seconds'] = $s->opd_wait_seconds + WorkingDays::seconds($s->waiting_since, now());
            $extra['waiting_since'] = null;
        }
        $s->update(['status' => $status] + $extra);
    }
}
