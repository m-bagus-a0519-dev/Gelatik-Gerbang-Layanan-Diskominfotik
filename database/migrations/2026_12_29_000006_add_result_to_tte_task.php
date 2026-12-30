<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tugas "Sertifikat TTE pejabat" belum punya daftar hasil, sehingga Tim Verifikasi mengunggah ulang berkas tim (uji 29 Des, F4).
 * Hanya diisi bila masih kosong. Versi layanan yang sudah terbit tetap memakai salinan lamanya sampai diterbitkan lagi.
 */
return new class extends Migration
{
    private const OUTPUTS = [['key' => 'surat_keterangan', 'label' => 'Surat keterangan penerbitan sertifikat', 'required' => false, 'official' => true]];

    public function up(): void
    {
        $this->swap(fn (array $now) => $now === [], self::OUTPUTS, 1);
    }

    public function down(): void
    {
        $this->swap(fn (array $now) => $now === self::OUTPUTS, [], -1);
    }

    private function swap(Closure $when, array $to, int $step): void
    {
        foreach (DB::table('packages')->where('code', 'sandi-tte')->get(['id', 'outputs', 'version']) as $p) {
            if ($when(json_decode($p->outputs ?? '[]', true) ?: [])) {
                DB::table('packages')->where('id', $p->id)->update(['outputs' => json_encode($to), 'version' => max(1, $p->version + $step)]);
            }
        }
    }
};
