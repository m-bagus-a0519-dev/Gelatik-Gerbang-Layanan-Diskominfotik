<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\User;

/**
 * Menyembunyikan nama petugas dinas dari akun OPD: yang tampil cukup nama tim atau jabatannya. Nama pemohon dan rekan OPD
 * tetap tampil. Data asli tidak diubah, sehingga riwayat internal dan jejak audit tetap memuat nama.
 */
final class OfficerNames
{
    /** Bagian kalimat riwayat yang memuat nama petugas => gantinya. Tambahkan di sini bila ada kalimat riwayat baru bernama. */
    private const PATTERNS = [
        'submitted' => ['/ diinput oleh .+\.$/u' => ' diinput petugas.'],
        'card_responded' => ['/" diisi oleh .+ atas nama OPD\.$/u' => '" diisi Tim Verifikasi atas nama OPD.'],
        'stage_started' => ['/^.+? \((.+)\) mulai mengerjakan "/u' => '$1 mulai mengerjakan "'],
        'card_closed' => ['/ ditutup oleh .+? tanpa jawaban OPD\./u' => ' ditutup oleh tim tanpa jawaban OPD.'],
        'stage_done' => ['/, diselesaikan oleh .+ \(ditunjuk: .+\)/u' => ''],
        'part_done' => ['/, diselesaikan oleh .+ \(ditunjuk: .+\)/u' => ''],
    ];

    /** Nama yang boleh dilihat OPD: orang OPD dengan namanya, petugas dengan nama timnya. */
    public static function forOpd(?User $actor): ?string
    {
        return $actor?->role === Role::Opd ? $actor->name : $actor?->unitLabel();
    }

    public static function description(Activity $a): string
    {
        $text = $a->description;
        if ($behalf = $a->meta['on_behalf'] ?? null) {
            $text = str_replace(" ({$behalf})", '', $text);
        }
        foreach (self::PATTERNS[$a->action] ?? [] as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }
}
