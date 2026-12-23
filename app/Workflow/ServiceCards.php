<?php

namespace App\Workflow;

use App\Enums\Role;
use App\Models\CardInstance;
use App\Models\FeatureSwitch;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\OpdAccounts;

/**
 * Aturan kartu layanan (milik versi layanan, disusun admin website): kartu paket mana yang tertutup isian baku,
 * isian mana yang diteruskan ke tahap tim (penerima), dan siapa yang boleh melihat isian rahasia.
 */
final class ServiceCards
{
    /** Awalan id kartu layanan di formulir pengajuan (kartu paket memakai id angka). */
    public const FORM_PREFIX = 's_';

    /**
     * Kartu paket tertutup kartu layanan bila punya isian, semua isian wajibnya memakai isian baku yang sudah
     * tersedia, dan minimal satu isiannya tersedia. Kartu informasi tanpa isian tidak pernah tertutup.
     */
    public static function covers(array $fields, array $components): bool
    {
        $inputs = array_filter($components, fn ($c) => ! ComponentRules::isDisplay($c));
        if (! $inputs || ! $fields) {
            return false;
        }
        $covered = fn ($c) => ! empty($c['field']) && in_array($c['field'], $fields, true);
        foreach ($inputs as $c) {
            if (! empty($c['required']) && ! $covered($c)) {
                return false;
            }
        }

        return (bool) array_filter($inputs, $covered);
    }

    /**
     * Kode tim penerima satu isian. Tanpa penerima, isian hanya untuk Tim Verifikasi. Bila sakelar penerima_isian
     * nonaktif (bawaan Rilis 1), null = semua tim di alur permohonan menerima isian itu.
     */
    public static function recipients(array $comp): ?array
    {
        // Rahasia satu-satunya pengecualian "semua tim membaca": tim yang dipilih berlaku walau sakelar nonaktif.
        if (! FeatureSwitch::enabled('penerima_isian') && (empty($comp['secret']) || empty($comp['recipients']))) {
            return null;
        }

        return array_values(array_filter($comp['recipients'] ?? []));
    }

    /**
     * Isian kartu layanan yang diteruskan ke satu tahap tim: penerimanya tim tahap itu, atau isian bakunya
     * dipakai kartu paket tahap itu (kartu paket yang tertutup). Hasil: [{card, component, value}].
     *
     * @param  iterable<CardInstance>  $serviceCards
     */
    public static function inputsFor(RequestStage $s, iterable $serviceCards, array $packageFields): array
    {
        $out = [];
        foreach ($serviceCards as $ci) {
            foreach ($ci->components ?? [] as $comp) {
                if (ComponentRules::isDisplay($comp)) {
                    continue;
                }
                $to = self::recipients($comp);
                $mine = $to === null || in_array($s->team->code, $to, true)
                    || (! empty($comp['field']) && in_array($comp['field'], $packageFields, true));
                if ($mine) {
                    $out[] = ['card' => $ci, 'component' => $comp];
                }
            }
        }

        return $out;
    }

    /**
     * Isian rahasia hanya terbaca oleh pemohon, Admin OPD-nya, dan anggota tim penerima (Tim Verifikasi bila tanpa penerima
     * atau bertanda periksa), dan disembunyikan dari semua orang setelah tahap tim penerima selesai.
     */
    public static function canSeeSecret(User $u, array $comp, ServiceRequest $r): bool
    {
        if (self::secretExpired($comp, $r)) {
            return false;
        }
        if ($u->role === Role::Opd) {
            return OpdAccounts::handles($u, $r);
        }
        $codes = self::recipients($comp) ?? $r->stages->where('type', 'team')->map(fn ($s) => $s->team->code)->unique()->values()->all();
        $teamIds = Team::whereIn('code', $codes)->pluck('id')->all();
        if (! $codes || ! empty($comp['verify'])) {
            $teamIds[] = Team::verification()?->id;
        }

        return (bool) array_intersect($teamIds, $u->workTeamIds());
    }

    /** Semua tahap tim penerima sudah selesai (atau dilewati/dihentikan): nilai rahasia tidak ditampilkan lagi. */
    public static function secretExpired(array $comp, ServiceRequest $r): bool
    {
        $codes = self::recipients($comp) ?? $r->stages->where('type', 'team')->map(fn ($s) => $s->team->code)->unique()->values()->all();
        if (! $codes) {
            return $r->isClosed();
        }
        $stages = $r->stages->filter(fn ($s) => in_array($s->team->code, $codes, true));

        return $stages->isNotEmpty() && $stages->every(fn ($s) => in_array($s->status, ['done', 'skipped', 'stopped'], true));
    }
}
