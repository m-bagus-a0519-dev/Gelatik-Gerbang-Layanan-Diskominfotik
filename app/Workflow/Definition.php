<?php

namespace App\Workflow;

use App\Models\FeatureSwitch;
use App\Models\ServiceVersion;

/**
 * Pembantu membaca definisi alur (JSON berversi di service_versions.definition).
 *
 * Bentuk ringkas:
 * {
 *   "verification_mode": "manual" | "auto",
 *   "phases": [{
 *     "key": "f1", "name": "...", "opened_by": "submission" | "opd" | "auto",
 *     "opening_card": {"title": "...", "description": "..."},     // bila opened_by = opd
 *     "result_label": "Surat pertimbangan teknis",
 *     "on_complete": {"inventory_status": "Pengembangan"},          // aksi otomatis (sakelar)
 *     "stages": [{"key": "ids1", "team": "IDS", "package": "ids-telaah", "name": "...",
 *                 "optional": false, "optional_hint": "...", "after": ["ver"] }],
 *     "gap_stages": [ ...tahap yang berjalan di masa jeda setelah fase selesai... ],
 *     "service_cards": [{"key": "surat", "title": "...", "components": [...]}],  // kartu layanan (pengajuan/pembuka fase)
 *     "items": [12, 13]                                                        // item kebutuhan yang ditawarkan di fase ini
 *   }]
 * }
 *
 * Tahap Verifikasi ("{fase}.ver") dan Konsolidasi ("{fase}.kons") ditambahkan otomatis.
 * "after": "ver" = setelah verifikasi fase itu; "@start" = mulai saat fase dibuka (bersamaan dengan verifikasi).
 * Tahap dengan beberapa "after" menunggu semuanya selesai.
 */
class Definition
{
    /** @param  array|null  $snapshot  salinan paket saat versi terbit (service_versions.package_snapshot) */
    public function __construct(public array $data, public ?array $snapshot = null) {}

    /** Definisi satu versi layanan beserta salinan paketnya (bila sudah terbit). */
    public static function of(ServiceVersion $v): self
    {
        return new self($v->definition ?? [], $v->package_snapshot);
    }

    /** Paket yang dipakai versi ini: dari salinan saat terbit, atau paket terkini untuk draf/versi lama tanpa salinan. */
    public function packages(): PackageSet
    {
        return new PackageSet($this->snapshot);
    }

    public function phases(): array
    {
        return $this->data['phases'] ?? [];
    }

    public function phase(string $key): ?array
    {
        foreach ($this->phases() as $p) {
            if ($p['key'] === $key) {
                return $p;
            }
        }

        return null;
    }

    public function phaseIndex(string $key): int
    {
        foreach ($this->phases() as $i => $p) {
            if ($p['key'] === $key) {
                return $i;
            }
        }

        return -1;
    }

    public function nextPhase(string $key): ?array
    {
        return $this->phases()[$this->phaseIndex($key) + 1] ?? null;
    }

    public function verificationMode(): string
    {
        return $this->data['verification_mode'] ?? 'manual';
    }

    public static function verKey(string $phase): string
    {
        return $phase.'.ver';
    }

    public static function konsKey(string $phase): string
    {
        return $phase.'.kons';
    }

    /** Ubah "after" dari definisi menjadi kunci tahap lengkap. */
    public static function resolveAfter(string $phase, ?array $after): array
    {
        $after = $after ?? ['ver'];
        $out = [];
        foreach ($after as $a) {
            if ($a === '@start') {
                continue;
            }
            $out[] = $a === 'ver' ? self::verKey($phase) : $a;
        }

        return array_values(array_unique($out));
    }

    /** Semua tahap tim di semua fase (untuk memilih item saat pengajuan). Tahap cabang OPD (type = opd) tidak termasuk. */
    public function allTeamStages(): array
    {
        $out = [];
        foreach ($this->phases() as $p) {
            foreach ($p['stages'] ?? [] as $s) {
                if (($s['type'] ?? 'team') !== 'opd') {
                    $out[] = $s + ['phase' => $p['key']];
                }
            }
            foreach ($p['gap_stages'] ?? [] as $s) {
                $out[] = $s + ['phase' => $p['key'], 'gap' => true];
            }
        }

        return $out;
    }

    /** Ambil definisi satu tahap (tim maupun cabang OPD) di fase tertentu. */
    public function stageDef(string $phaseKey, string $stageKey): ?array
    {
        foreach ($this->phase($phaseKey)['stages'] ?? [] as $s) {
            if (($s['key'] ?? '') === $stageKey) {
                return $s;
            }
        }

        return null;
    }

    /**
     * Apakah fase butuh Tim Verifikasi memeriksa (Fitur baris 43). Tidak, bila layanan darurat, atau fase berkartu layanan
     * yang tidak punya isian bertanda periksa, tanpa kartu Tim Verifikasi bentuk lama, dan tanpa tahap opsional yang harus
     * diklasifikasi manual. Fase bentuk lama (tanpa kunci service_cards) selalu diperiksa.
     */
    public function needsVerification(array $phase): bool
    {
        if (! empty($phase['verify_always'])) {
            return true; // layanan darurat yang disusun sejak docs/28 R2: diperiksa sambil tim teknis bekerja
        }
        if ($this->verificationMode() === 'auto' || ($phase['verify'] ?? null) === false) {
            return false;
        }
        // "verify": kotak Tim Verifikasi digambar di awal bagian (penyusun alur), diperiksa walau tanpa isian bertanda.
        if (! empty($phase['verify']) || ! array_key_exists('service_cards', $phase) || ! empty($phase['ver_cards'])) {
            return true;
        }
        foreach ($phase['service_cards'] as $c) {
            foreach ($c['components'] ?? [] as $comp) {
                if (! empty($comp['verify'])) {
                    return true;
                }
            }
        }
        $follows = FeatureSwitch::enabled('opsional_ikut_isian');
        foreach ($phase['stages'] ?? [] as $s) {
            if (! empty($s['optional']) && (empty($s['optional_field']) || ! $follows)) {
                return true;
            }
        }

        return false;
    }

    /** Semua kartu layanan beserta kunci fasenya. */
    public function serviceCards(): array
    {
        $out = [];
        foreach ($this->phases() as $p) {
            foreach ($p['service_cards'] ?? [] as $c) {
                $out[] = $c + ['phase' => $p['key']];
            }
        }

        return $out;
    }

    /** Isian baku yang sudah disediakan kartu layanan dari fase pertama sampai fase ini (termasuk). */
    public function fieldsUpTo(string $phaseKey): array
    {
        $fields = [];
        foreach ($this->phases() as $p) {
            foreach ($p['service_cards'] ?? [] as $c) {
                foreach ($c['components'] ?? [] as $comp) {
                    if (! empty($comp['field'])) {
                        $fields[] = $comp['field'];
                    }
                }
            }
            if ($p['key'] === $phaseKey) {
                break;
            }
        }

        return array_values(array_unique($fields));
    }

    /** Tahap (fase berapa pun) yang memakai paket dengan kode itu. */
    public function stagesWithPackage(string $code): array
    {
        return array_values(array_filter($this->allTeamStages(), fn ($s) => ($s['package'] ?? null) === $code));
    }
}
