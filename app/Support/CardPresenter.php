<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Workflow\AnswerRepair;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use App\Workflow\ServiceCards;

/**
 * Menyusun kartu permohonan untuk halaman React: nilai isian dan berkas, isian rahasia yang disembunyikan,
 * petunjuk verifikasi (internal saja), tawaran item di kartu pembuka fase, serta isian kartu layanan
 * yang diteruskan ke satu tahap tim ("masukan dari OPD").
 */
final class CardPresenter
{
    public static function card(CardInstance $c, ServiceRequest $r, User $u, $templates): array
    {
        $stage = $c->stage;
        $canRespond = $c->status === 'open' && $c->kind === 'request' && (Access::isOpdOf($u, $r) || OnBehalf::represents($u, $r));

        return [
            'id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'kind' => $c->kind, 'purpose' => $c->purpose,
            'status' => $c->status, 'info_status' => $c->info_status, 'message' => $c->message,
            'stage' => $stage ? ['key' => $stage->stage_key, 'name' => $stage->name, 'phase' => $stage->phase_key, 'team' => $stage->team->name, 'color' => $stage->team->color, 'type' => $stage->type] : null,
            'components' => collect($c->components)->map(fn ($comp) => self::component($comp, $c, $r, $u, $templates, $canRespond))->values(),
            'can_respond' => $canRespond,
            'can_close' => $c->status === 'open' && $c->kind === 'request' && $stage && ! in_array($c->purpose, ['perbaikan', 'opening', 'service'], true)
                && ! $r->isClosed() && Access::canActOnStage($u, $stage),
            'close_reason' => $c->close_reason,
            'offer' => $canRespond && $c->purpose === 'opening' ? OpeningItems::offer($r, $c) : null,
            'responded_at' => $c->responded_at?->toIso8601String(),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /** Satu komponen beserta nilainya. Petunjuk verifikasi dan penerima hanya untuk internal; rahasia mengikuti ServiceCards. */
    public static function component(array $comp, CardInstance $c, ServiceRequest $r, User $u, $templates, bool $filling = false): array
    {
        $out = $comp + [
            'template' => ! empty($comp['template_id']) && isset($templates[$comp['template_id']]) ? ['name' => $templates[$comp['template_id']], 'url' => "/template/{$comp['template_id']}"] : null,
            'value' => null,
        ];
        if ($u->role === Role::Opd) {
            unset($out['verify_hint'], $out['recipients'], $out['verify']);
        }
        if (ComponentRules::isDisplay($comp)) {
            return $out;
        }
        if (! empty($comp['replaces'])) {
            $out['before'] = self::before($comp, $r);
            if ($filling && $comp['type'] !== 'upload') {
                $out['initial'] = $out['before']; // OPD cukup membetulkan jawaban lamanya
            }
        } elseif (AnswerRepair::repaired($r, $c, $comp['key'])) {
            $out['repaired'] = true;
        }
        // Yang sedang mengisi kartu terbuka perlu isiannya; setelah terkirim, aturan rahasia berlaku lagi.
        if (! $filling && ! empty($comp['secret']) && ! ServiceCards::canSeeSecret($u, $comp, $r)) {
            return $out + ['hidden' => ServiceCards::secretExpired($comp, $r) ? 'expired' : 'restricted'];
        }
        if ($comp['type'] === 'upload') {
            $out['value'] = self::fileValue($c->file($comp['key']));
        } else {
            $out['value'] = $c->responses[$comp['key']] ?? null;
        }

        return $out;
    }

    /** Jawaban sebelum diperbaiki, di formulir perbaikan. Jawaban lama isian rahasia tidak pernah disimpan. */
    private static function before(array $comp, ServiceRequest $r): mixed
    {
        $old = $comp['before'] ?? null;

        return $comp['type'] === 'upload' ? self::fileValue(isset($old['attachment_id']) ? $r->attachments->firstWhere('id', $old['attachment_id']) : null) : $old;
    }

    private static function fileValue(?Attachment $a): ?array
    {
        return $a ? ['name' => $a->original_name, 'url' => "/lampiran/{$a->id}", 'size' => $a->size] : null;
    }

    /** Jawaban OPD yang diperiksa Tim Verifikasi di bagian itu: formulir layanan, formulir pembuka, dan perbaikan berkas (docs/28 B4). */
    public static function verificationInputs(RequestStage $s, ServiceRequest $r, User $u): array
    {
        return $r->cards->where('request_stage_id', $s->id)->where('kind', 'request')->whereIn('purpose', ['service', 'opening', 'perbaikan'])->whereNotNull('responded_at')
            ->map(fn ($ci) => ['card' => $ci->message ? "{$ci->title}: {$ci->message}" : $ci->title, 'status' => $ci->status,
                'components' => collect($ci->components ?? [])->reject(fn ($c) => ComponentRules::isDisplay($c) || self::replacing($c, $ci))->map(fn ($c) => self::component($c, $ci, $r, $u, []))->values()->all()])
            ->filter(fn ($g) => $g['components'])->values()->all();
    }

    /** Isian kartu layanan untuk tahap tim (penerima atau isian baku paketnya), dikelompokkan per kartu. */
    public static function stageInputs(RequestStage $s, ServiceRequest $r, User $u): array
    {
        $serviceCards = $r->cards->whereIn('purpose', ['service', 'followup', 'opd_stage']);
        $packageFields = $s->package
            ? Definition::of($r->version)->packages()->cards($s->package->code)->flatMap(fn ($c) => collect($c->components ?? [])->pluck('field'))->filter()->unique()->values()->all()
            : [];
        $out = [];
        foreach (ServiceCards::inputsFor($s, $serviceCards, $packageFields) as ['card' => $ci, 'component' => $comp]) {
            $out[$ci->id] ??= ['card' => $ci->title, 'status' => $ci->status, 'components' => []];
            $out[$ci->id]['components'][] = self::component($comp, $ci, $r, $u, []);
        }

        // Perbaikan berkas yang tidak menunjuk pertanyaan tertentu tetap harus sampai ke tim (uji 29 Des, F1).
        foreach ($r->cards->where('purpose', 'perbaikan')->whereNotNull('responded_at') as $ci) {
            if ($comps = array_values(array_filter($ci->components ?? [], fn ($c) => ! self::replacing($c, $ci)))) {
                $out[$ci->id] = ['card' => $ci->message ? "{$ci->title}: {$ci->message}" : $ci->title, 'status' => $ci->status,
                    'components' => array_map(fn ($c) => self::component($c, $ci, $r, $u, []), $comps)];
            }
        }

        // Jawaban OPD atas permintaan langkah ini sendiri dan langkah sebelumnya (Kembalikan ke OPD, pesan, klarifikasi, formulir tugas).
        foreach ($r->cards->whereIn('request_stage_id', [$s->id, ...OutputPresenter::upstream($r, $s)->pluck('id')])->where('kind', 'request')->whereIn('purpose', ['card', 'tanya_opd'])->whereNotNull('responded_at') as $ci) {
            if ($comps = array_values(array_filter($ci->components ?? [], fn ($c) => ! self::replacing($c, $ci)))) {
                $out[$ci->id] = ['card' => $ci->message ? "{$ci->title}: {$ci->message}" : $ci->title, 'status' => $ci->status,
                    'components' => array_map(fn ($c) => self::component($c, $ci, $r, $u, []), $comps)];
            }
        }

        return array_values($out);
    }

    /** Isian perbaikan yang tidak perlu diulang: sudah menempati pertanyaan aslinya, atau penjelasan opsional yang kosong. */
    private static function replacing(array $comp, CardInstance $ci): bool
    {
        return ! empty($comp['replaces'])
            || (($ci->purpose === 'perbaikan' || collect($ci->components)->contains(fn ($c) => ! empty($c['replaces']))) && empty($comp['required']) && blank($ci->responses[$comp['key']] ?? null));
    }
}
