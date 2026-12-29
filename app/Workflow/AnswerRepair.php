<?php

namespace App\Workflow;

use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Support\OutputPresenter;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Perbaikan per pertanyaan (uji 29 Des, F1): Tim Verifikasi atau tim teknis menunjuk jawaban yang salah, OPD menggantinya di formulir perbaikan,
 * lalu jawaban baru menempati pertanyaan aslinya sehingga semua tim membaca yang baru. Jawaban lama tersimpan di formulir perbaikan ("before").
 */
final class AnswerRepair
{
    /** Pengaturan yang hanya berarti di formulir asal. Penerima dan tanda periksa isian rahasia tetap dibawa karena menentukan siapa yang membaca. */
    private const DROPPED = ['as_title', 'field', 'prefill', 'need', 'verify_hint', 'show_if'];

    /** Pertanyaan yang bisa diminta ulang oleh langkah ini: [{ref, card, label, type}]. */
    public static function offer(ServiceRequest $r, RequestStage $s): array
    {
        return self::answered($r, $s)->flatMap(fn (CardInstance $ci) => collect($ci->components ?? [])
            ->filter(fn ($c) => ! ComponentRules::isDisplay($c) && self::readable($c, $s) && CardValueRules::visible($c, $ci->components, $ci->responses ?? []))
            ->map(fn ($c) => ['ref' => self::ref($ci, $c['key']), 'card' => $ci->title, 'label' => $c['label'], 'type' => $c['type']]))
            ->values()->all();
    }

    /** Isi formulir pengembalian: pertanyaan yang ditunjuk, lalu penjelasan yang menjadi opsional dan tempat lampiran bawaan. $s = langkah yang meminta. */
    public static function form(ServiceRequest $r, RequestStage $s, array $refs, array $general): array
    {
        if (array_diff($refs, array_column(self::offer($r, $s), 'ref'))) {
            throw ValidationException::withMessages(['fields' => 'Isian yang dipilih tidak ada di permohonan ini. Muat ulang halaman, lalu pilih lagi.']);
        }

        return [...self::components($r, $s, $refs), ...array_map(fn ($c) => $c['type'] === 'upload' ? $c : ['required' => false] + $c, $general)];
    }

    /** Isian formulir perbaikan untuk pertanyaan yang ditunjuk, beserta pertanyaan lain yang tampilnya bergantung padanya. */
    private static function components(ServiceRequest $r, RequestStage $s, array $refs): array
    {
        $out = [];
        foreach (self::answered($r, $s) as $ci) {
            $comps = array_filter($ci->components ?? [], fn ($c) => ! ComponentRules::isDisplay($c));
            $chosen = array_values(array_filter(array_column($comps, 'key'), fn ($k) => in_array(self::ref($ci, $k), $refs, true)));
            $keys = $chosen;
            do {
                $before = count($keys);
                foreach ($comps as $c) {
                    if (in_array($c['show_if']['key'] ?? null, $keys, true) && ! in_array($c['key'], $keys, true)) {
                        $keys[] = $c['key'];
                    }
                }
            } while (count($keys) > $before);
            foreach ($comps as $c) {
                if (! in_array($c['key'], $keys, true)) {
                    continue;
                }
                $new = array_diff_key($c, array_flip(self::DROPPED));
                $new['key'] = self::newKey($ci, $c['key']);
                $new['replaces'] = ['card' => $ci->id, 'key' => $c['key']];
                if (in_array($c['key'], $chosen, true)) {
                    $new['required'] = true;
                }
                if (in_array($c['show_if']['key'] ?? null, $keys, true)) {
                    $new['show_if'] = ['key' => self::newKey($ci, $c['show_if']['key'])] + $c['show_if'];
                }
                if (empty($c['secret'])) {
                    $new['before'] = $ci->responses[$c['key']] ?? null;
                }
                $out[] = $new;
            }
        }

        return $out;
    }

    /** Pindahkan jawaban formulir perbaikan yang baru dikirim ke pertanyaan aslinya. */
    public static function apply(CardInstance $repair): void
    {
        foreach ($repair->components ?? [] as $c) {
            if (empty($c['replaces']) || ! array_key_exists($c['key'], $repair->responses ?? [])) {
                continue; // penjelasan, atau berkas opsional yang tidak diganti
            }
            $origin = CardInstance::where('service_request_id', $repair->service_request_id)->find($c['replaces']['card']);
            if (! $origin) {
                continue;
            }
            $key = $c['replaces']['key'];
            $old = $origin->responses[$key] ?? null;
            $new = $repair->responses[$c['key']];
            $origin->update(['responses' => [$key => $new] + ($origin->responses ?? [])]);
            self::retitle($origin, $key, $old, $new);
        }
    }

    /** Jawaban ini sudah diganti lewat perbaikan? */
    public static function repaired(ServiceRequest $r, CardInstance $ci, string $key): bool
    {
        return $r->cards->whereNotNull('responded_at')
            ->contains(fn ($x) => collect($x->components)->contains(fn ($c) => ($c['replaces'] ?? null) == ['card' => $ci->id, 'key' => $key] && array_key_exists($c['key'], $x->responses ?? [])));
    }

    /** Formulir yang sudah dijawab OPD: milik pemeriksaan itu sendiri, atau semua yang terbaca tim, termasuk formulir tugas tim (card_id). */
    private static function answered(ServiceRequest $r, RequestStage $s): Collection
    {
        $q = CardInstance::where('service_request_id', $r->id)->where('kind', 'request')->whereNotNull('responded_at')->orderBy('id');

        if ($s->type === 'verification') {
            return $q->where('request_stage_id', $s->id)->where(fn ($w) => $w->whereIn('purpose', ['service', 'opening'])->orWhereNotNull('card_id'))->get();
        }
        $seen = [$s->id, ...OutputPresenter::upstream($r, $s)->pluck('id')]; // sama dengan bahan yang tampil ke tim (CardPresenter::stageInputs)

        return $q->where(fn ($w) => $w->whereIn('purpose', ['service', 'followup', 'opd_stage'])
            ->orWhere(fn ($c) => $c->whereNotNull('card_id')->whereIn('request_stage_id', $seen)))->get();
    }

    /** Tim hanya meminta ulang jawaban yang boleh dibacanya (isian rahasia punya penerima). */
    private static function readable(array $c, RequestStage $s): bool
    {
        $to = ServiceCards::recipients($c);

        return $s->type === 'verification' || $to === null || in_array($s->team->code, $to, true);
    }

    /** Judul permohonan yang diambil dari jawaban ikut berganti, kecuali OPD menulis judul sendiri. */
    private static function retitle(CardInstance $origin, string $key, mixed $old, mixed $new): void
    {
        $comp = collect($origin->components)->firstWhere('key', $key);
        $r = ServiceRequest::find($origin->service_request_id);
        if (is_string($old) && is_string($new) && trim($new) !== '' && TitleQuestion::usable($comp ?? []) && $r->title === mb_substr(trim($old), 0, TitleQuestion::MAX)) {
            $r->update(['title' => mb_substr(trim($new), 0, TitleQuestion::MAX)]);
        }
    }

    private static function ref(CardInstance $ci, string $key): string
    {
        return "{$ci->id}:{$key}";
    }

    private static function newKey(CardInstance $ci, string $key): string
    {
        return "p{$ci->id}_{$key}";
    }
}
